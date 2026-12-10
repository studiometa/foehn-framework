<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Discovery;

use Studiometa\Foehn\Attributes\AsDiscovery;
use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Contracts\ConfiguresPostType;
use Studiometa\Foehn\Discovery\Concerns\IsWpDiscovery;
use Studiometa\Foehn\PostTypes\PostTypeBuilder;
use Studiometa\Foehn\PostTypes\PostTypeRegistry;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;
use Timber\Post;

/**
 * Discovers classes marked with #[AsPostType] attribute
 * and registers them as WordPress custom post types.
 */
#[AsDiscovery(phase: DiscoveryPhase::Main)]
final class PostTypeDiscovery implements Discovery
{
    use IsWpDiscovery;

    /** The priority of the class map filter: before #[AsTimberModel], which wins. */
    public const int CLASSMAP_PRIORITY = 5;

    public function __construct(
        private readonly DiscoveryProblems $problems,
    ) {}

    /**
     * Discover post type attributes on classes.
     *
     * @param DiscoveryLocation $location
     * @param ClassReflector $class
     */
    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        if (!$this->isConcrete($class)) {
            return;
        }

        $attribute = $class->getAttribute(AsPostType::class);

        if ($attribute === null) {
            return;
        }

        if (!$class->getReflection()->isSubclassOf(Post::class)) {
            $this->problems->report(
                $location,
                $class->getName(),
                '#[AsPostType]',
                sprintf(
                    '%s has #[AsPostType] but does not extend %s, so the post type is not registered.',
                    $class->getName(),
                    Post::class,
                ),
                sprintf('Declare %s with `extends \\%s`.', $class->getName(), Post::class),
            );

            return;
        }

        $this->addItem($location, [
            'attribute' => $attribute,
            'className' => $class->getName(),
            // is_a() rather than $class->implements(): Tempest's helper is gated on
            // isInstantiable(), and Timber\Post declares a protected constructor, so
            // every model built on it reports false. That silently dropped
            // configurePostType() — the rewrite slug a post type asked for was never
            // applied and its archive answered 404.
            'implementsConfig' => is_a($class->getName(), ConfiguresPostType::class, allow_string: true),
        ]);
    }

    /**
     * Apply discovered post types by registering them with WordPress.
     */
    public function apply(): void
    {
        foreach ($this->itemsByOrder() as $item) {
            $this->registerPostType($item);
        }
    }

    /**
     * Register a single post type with WordPress.
     *
     * @param array<string, mixed> $item
     */
    private function registerPostType(array $item): void
    {
        $className = $item['className'];
        $implementsConfig = $item['implementsConfig'];
        /** @var AsPostType $attribute */
        $attribute = $item['attribute'];
        $builder = PostTypeBuilder::fromAttribute($attribute);

        // Allow class to customize the builder
        if ($implementsConfig) {
            /** @var ConfiguresPostType $className */
            $builder = $className::configurePostType($builder);
        }

        // Register the post type
        $builder->register();

        // Register in PostTypeRegistry for QueriesPostType trait
        PostTypeRegistry::register($className, $attribute->name);

        // Register Timber class map
        $this->registerTimberClassMap($attribute->name, $className);
    }

    /**
     * Register the Timber class map for this post type.
     *
     * At priority 5, before the #[AsTimberModel] mappings at the default priority, so a
     * Timber model declared for the same post type wins. A package that registers a post
     * type with its own model class (`place` in studiometa/foehn-places) leaves the
     * project free to map a subclass. Without the rule, the winner would follow the order
     * the discoveries apply in: post types apply on `init`, after the Timber models of
     * `after_setup_theme`, so the package class would always win.
     *
     * @param string $postType
     * @param class-string $className
     */
    private function registerTimberClassMap(string $postType, string $className): void
    {
        add_filter(
            'timber/post/classmap',
            static function (array $map) use ($postType, $className): array {
                $map[$postType] = $className;

                return $map;
            },
            self::CLASSMAP_PRIORITY,
        );
    }
}
