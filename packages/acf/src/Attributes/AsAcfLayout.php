<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Attributes;

use Attribute;

/**
 * Register a class as a layout of ACF flexible content fields.
 *
 * The class must implement AcfLayoutInterface. A flexible content field accepts it
 * when its fields list it with `AcfLayouts::of()`, and the `flexible()` Twig function
 * renders its rows with its template.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsAcfLayout
{
    /**
     * @param string $name Layout name. ACF stores it in each row (`acf_fc_layout`), so a
     *                     new name loses the rows of the old one. The class name is not stored.
     * @param string $title Layout label in the editor
     * @param string|null $template Twig template, without extension (null = `flexible/<name>`)
     */
    public function __construct(
        public string $name,
        public string $title,
        public ?string $template = null,
    ) {}

    /**
     * Get the Twig template that renders the layout.
     */
    public function getTemplate(): string
    {
        return $this->template ?? 'flexible/' . $this->name;
    }
}
