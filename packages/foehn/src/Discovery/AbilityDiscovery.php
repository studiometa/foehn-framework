<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Discovery;

use InvalidArgumentException;
use ReflectionNamedType;
use Studiometa\Foehn\Abilities\DtoMapper;
use Studiometa\Foehn\Abilities\DtoSchema;
use Studiometa\Foehn\Abilities\DtoType;
use Studiometa\Foehn\Abilities\UnsupportedDtoType;
use Studiometa\Foehn\Attributes\AsAbility;
use Studiometa\Foehn\Attributes\AsDiscovery;
use Studiometa\Foehn\Discovery\Concerns\IsWpDiscovery;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;
use WP_Error;

use function Tempest\Container\get;

/**
 * Discovers classes marked with #[AsAbility] and registers them with the Abilities
 * API of WordPress, on `wp_abilities_api_init`.
 *
 * The JSON Schemas come from reflection, so they are made in discover() and go into
 * the discovery cache with the item: a warm request reflects nothing. A class whose
 * input or output has a type with no JSON Schema is not registered, and
 * `wp foehn inspect problems` names the property.
 *
 * The callbacks are built in apply(), from the class name: a closure cannot go
 * through the discovery cache. The instance comes from the container when the
 * ability runs.
 */
#[AsDiscovery(phase: DiscoveryPhase::Main)]
final class AbilityDiscovery implements Discovery
{
    use IsWpDiscovery;

    /**
     * The first WordPress version that reads `meta.public` for the REST API.
     */
    private const string PUBLIC_META_VERSION = '7.1';

    public function __construct(
        private readonly DiscoveryProblems $problems,
    ) {}

    /**
     * Discover the ability attribute on a class, and make the schemas of its input and output.
     */
    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        if (!$this->isConcrete($class)) {
            return;
        }

        $attribute = $class->getAttribute(AsAbility::class);

        if ($attribute === null) {
            return;
        }

        if (preg_match('#^[a-z0-9-]+/[a-z0-9-]+$#', $attribute->name) !== 1) {
            $this->reject(
                $location,
                $class,
                sprintf('has the name "%s", which WordPress refuses', $attribute->name),
                'Use `namespace/name`, with lowercase letters, digits and dashes only, for example `theme/find-events`.',
            );

            return;
        }

        $reflection = $class->getReflection();
        $fix = sprintf(
            'Give %s a public __invoke() method with no parameter, or with one parameter typed with an input DTO class.',
            $class->getName(),
        );

        if (!$reflection->hasMethod('__invoke') || !$reflection->getMethod('__invoke')->isPublic()) {
            $this->reject($location, $class, 'has no public __invoke() method', $fix);

            return;
        }

        $invoke = $reflection->getMethod('__invoke');
        $parameters = $invoke->getParameters();

        if (count($parameters) > 1) {
            $this->reject(
                $location,
                $class,
                sprintf('has an __invoke() method with %d parameters instead of one', count($parameters)),
                $fix,
            );

            return;
        }

        $inputClass = null;

        if ($parameters !== []) {
            $type = $parameters[0]->getType();

            if (!$type instanceof ReflectionNamedType || $type->isBuiltin() || enum_exists($type->getName())) {
                $this->reject($location, $class, 'has an __invoke() parameter that is not typed with a class', $fix);

                return;
            }

            /** @var class-string $inputClass */
            $inputClass = $type->getName();
        }

        try {
            $inputSchema = $inputClass === null ? null : self::inputSchema($inputClass);
            $outputType = DtoType::ofReturn($invoke);
            $outputSchema = $outputType === null ? null : DtoSchema::ofType($outputType);
        } catch (UnsupportedDtoType $exception) {
            $this->reject(
                $location,
                $class,
                'has an input or output that JSON Schema cannot describe',
                $exception->getMessage(),
            );

            return;
        }

        $this->addItem($location, [
            'attribute' => $attribute,
            'className' => $class->getName(),
            'inputClass' => $inputClass,
            'inputSchema' => $inputSchema,
            'outputSchema' => $outputSchema,
        ]);
    }

    /**
     * Register the abilities when WordPress builds its registry of abilities.
     */
    public function apply(): void
    {
        add_action('wp_abilities_api_init', function (): void {
            foreach ($this->getItems() as $item) {
                /** @var array<string, mixed> $item */
                $this->register($item);
            }
        });
    }

    /**
     * The arguments of `wp_register_ability()` for one discovered ability.
     *
     * The one place that maps the attribute to the Abilities API: a change of the API
     * is a change here.
     *
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    private static function arguments(array $item): array
    {
        /** @var AsAbility $attribute */
        $attribute = $item['attribute'];
        /** @var class-string $className */
        $className = $item['className'];
        /** @var class-string|null $inputClass */
        $inputClass = $item['inputClass'];
        $capability = $attribute->capability;

        $arguments = [
            'label' => $attribute->label,
            'description' => $attribute->description,
            'category' => $attribute->category,
            'execute_callback' => self::executeCallback($className, $inputClass),
            'permission_callback' => static fn(): bool => current_user_can($capability),
            'meta' => self::meta($attribute),
        ];

        if ($item['inputSchema'] !== null) {
            $arguments['input_schema'] = $item['inputSchema'];
        }

        if ($item['outputSchema'] !== null) {
            $arguments['output_schema'] = $item['outputSchema'];
        }

        return $arguments;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function register(array $item): void
    {
        /** @var AsAbility $attribute */
        $attribute = $item['attribute'];

        // discover() keeps only names that match `namespace/name` in lowercase, so the
        // name holds a slash and is never "0": the stubs ask for a truthy string.
        // @mago-expect analysis:possibly-invalid-argument
        wp_register_ability($attribute->name, self::arguments($item));
    }

    /**
     * The object schema of the input DTO.
     *
     * When the DTO requires no value, an empty object is the default: an agent may
     * then run the ability with no input, and WordPress applies the default.
     *
     * @param class-string $inputClass
     * @return array<string, mixed>
     */
    private static function inputSchema(string $inputClass): array
    {
        $schema = DtoSchema::ofClass($inputClass);

        if (!array_key_exists('required', $schema)) {
            $schema['default'] = [];
        }

        return $schema;
    }

    /**
     * `meta.public`, `meta.annotations`, and `meta.show_in_rest` on WordPress 7.0,
     * which does not read `meta.public` for the REST API.
     *
     * An annotation that the attribute does not set stays out of `meta.annotations`:
     * WordPress then gives it its default, null.
     *
     * @return array<string, bool|array<string, bool>>
     */
    private static function meta(AsAbility $attribute): array
    {
        $meta = ['public' => $attribute->public];
        $annotations = array_filter(
            [
                'readonly' => $attribute->readonly,
                'destructive' => $attribute->destructive,
                'idempotent' => $attribute->idempotent,
            ],
            static fn(?bool $value): bool => $value !== null,
        );

        if ($annotations !== []) {
            $meta['annotations'] = $annotations;
        }

        if (version_compare(wp_get_wp_version(), self::PUBLIC_META_VERSION, '<')) {
            $meta['show_in_rest'] = $attribute->public;
        }

        return $meta;
    }

    /**
     * The callback that runs the ability: the input becomes the DTO, the output
     * becomes JSON values.
     *
     * @param class-string $className
     * @param class-string|null $inputClass
     */
    private static function executeCallback(string $className, ?string $inputClass): callable
    {
        return static function (mixed $input = null) use ($className, $inputClass): mixed {
            /** @var callable $ability */
            $ability = get($className);

            if ($inputClass === null) {
                return self::output($ability());
            }

            try {
                $dto = DtoMapper::hydrate($inputClass, $input);
            } catch (InvalidArgumentException $exception) {
                return new WP_Error('foehn_ability_invalid_input', $exception->getMessage(), ['status' => 400]);
            }

            return self::output($ability($dto));
        };
    }

    /**
     * The output of an ability as JSON values. A WP_Error stays a WP_Error.
     */
    private static function output(mixed $result): mixed
    {
        return $result instanceof WP_Error ? $result : DtoMapper::extract($result);
    }

    /**
     * Report a class that has #[AsAbility] but cannot be registered.
     */
    private function reject(DiscoveryLocation $location, ClassReflector $class, string $what, string $fix): void
    {
        $this->problems->report(
            $location,
            $class->getName(),
            '#[AsAbility]',
            sprintf('%s has #[AsAbility] but %s, so the ability is not registered.', $class->getName(), $what),
            $fix,
        );
    }
}
