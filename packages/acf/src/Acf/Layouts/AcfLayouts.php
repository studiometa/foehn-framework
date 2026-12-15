<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Acf\Layouts;

use InvalidArgumentException;
use LogicException;
use ReflectionClass;
use ReflectionMethod;
use StoutLogic\AcfBuilder\FieldsBuilder;
use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Studiometa\Foehn\Contracts\AcfBlockInterface;
use Studiometa\Foehn\Contracts\AcfLayoutInterface;

/**
 * The layouts of a flexible content field, from #[AsAcfLayout] and #[AsAcfBlock] classes.
 *
 * ```php
 * $fields
 *     ->addFlexibleContent('sections', ['button_label' => 'Add a section'])
 *     ->addLayouts(AcfLayouts::of(QuoteLayout::class, HeroBlock::class));
 * ```
 *
 * Each layout is named after the `name` of its attribute and labelled with its
 * `title`, and has the fields of the class. The keys of its fields come from the
 * layout name, not from the class name, so a renamed class keeps its content.
 */
final class AcfLayouts
{
    /**
     * The classes whose fields are being built, to stop a layout that contains itself.
     *
     * @var array<class-string, true>
     */
    private static array $building = [];

    /**
     * Get the layouts of a flexible content field.
     *
     * @param class-string<AcfLayoutInterface|AcfBlockInterface> ...$classNames
     * @return list<FieldsBuilder>
     * @throws InvalidArgumentException When a class is not a layout, or when two classes have the same layout name
     */
    public static function of(string ...$classNames): array
    {
        $layouts = [];

        foreach ($classNames as $className) {
            $layout = self::layout($className);
            $name = $layout->getName();

            if (array_key_exists($name, $layouts)) {
                throw new InvalidArgumentException(sprintf(
                    'Two layouts of the same flexible content field are named "%s". Give %s another name.',
                    $name,
                    $className,
                ));
            }

            $layouts[$name] = $layout;
        }

        return array_values($layouts);
    }

    /**
     * Get one layout, for `addLayout()` with arguments such as `display` or `max`.
     *
     * @param class-string<AcfLayoutInterface|AcfBlockInterface> $className
     * @throws InvalidArgumentException When the class is not a layout
     * @throws LogicException When the fields of the class contain the layout itself
     */
    public static function layout(string $className): FieldsBuilder
    {
        $attribute = self::attribute($className);

        if (array_key_exists($className, self::$building)) {
            throw new LogicException(sprintf(
                'The fields of %s contain a flexible content field with the layout %s itself.',
                $className,
                $attribute->name,
            ));
        }

        self::$building[$className] = true;

        try {
            $fields = new ReflectionMethod($className, 'fields')->invoke(null);
        } finally {
            unset(self::$building[$className]);
        }

        if (!$fields instanceof FieldsBuilder) {
            throw new InvalidArgumentException(sprintf('%s::fields() does not return a FieldsBuilder.', $className));
        }

        $layout = new FieldsBuilder($attribute->name, ['label' => $attribute->title]);
        $layout->addFields($fields);

        return $layout;
    }

    /**
     * Get the attribute that makes a class a layout.
     *
     * @param class-string $className
     * @throws InvalidArgumentException When the class has no layout or block attribute
     */
    public static function attribute(string $className): AsAcfLayout|AsAcfBlock
    {
        if (!class_exists($className)) {
            throw new InvalidArgumentException(sprintf('The layout class %s does not exist.', $className));
        }

        $reflection = new ReflectionClass($className);

        if ($reflection->implementsInterface(AcfLayoutInterface::class)) {
            $attributes = $reflection->getAttributes(AsAcfLayout::class);

            if ($attributes !== []) {
                return $attributes[0]->newInstance();
            }
        }

        if ($reflection->implementsInterface(AcfBlockInterface::class)) {
            $attributes = $reflection->getAttributes(AsAcfBlock::class);

            if ($attributes !== []) {
                return $attributes[0]->newInstance();
            }
        }

        throw new InvalidArgumentException(sprintf(
            '%s is not a layout. Give it #[AsAcfLayout] and %s, or #[AsAcfBlock] and %s.',
            $className,
            AcfLayoutInterface::class,
            AcfBlockInterface::class,
        ));
    }
}
