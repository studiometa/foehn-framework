<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Config;

/**
 * Configuration of the image transformer.
 *
 * ```php
 * // app/image.config.php
 * use Studiometa\Foehn\Config\ImageConfig;
 * use Studiometa\Foehn\Images\GlideTransformer;
 *
 * return new ImageConfig(transformer: GlideTransformer::class);
 * ```
 */
final readonly class ImageConfig
{
    public function __construct(
        /**
         * Image transformer to use, as a class implementing `ImageTransformer`.
         *
         * Null means `NullTransformer`: `image_url()` gives back the URL it was
         * given, so a template written against the interface renders correctly on
         * a project that transforms nothing.
         *
         * @var class-string|null
         */
        public ?string $transformer = null,
    ) {}
}
