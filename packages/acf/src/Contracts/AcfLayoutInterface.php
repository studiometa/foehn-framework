<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Contracts;

use StoutLogic\AcfBuilder\FieldsBuilder;

/**
 * Interface for the layouts of ACF flexible content fields.
 *
 * Implement this interface to create a layout with the #[AsAcfLayout] attribute.
 * An ACF block can also be a layout: see `AcfLayouts::of()`.
 */
interface AcfLayoutInterface
{
    /**
     * Define the ACF fields of the layout.
     *
     * @return FieldsBuilder The configured fields builder
     */
    public static function fields(): FieldsBuilder;

    /**
     * Compose data for the template.
     *
     * Return `$fields` when there is nothing to change. May return a plain array or an
     * Arrayable DTO (which is flattened to an array before the template renders).
     *
     * @param array{name: string, index: int, id: string} $layout The layout name, the row index and an ID for the markup
     * @param array<string, mixed> $fields Field values of the row, keyed by field name
     * @return array<string, mixed>|Arrayable Context for the template
     */
    public function compose(array $layout, array $fields): array|Arrayable;
}
