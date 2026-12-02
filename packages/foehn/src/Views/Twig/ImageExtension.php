<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Views\Twig;

use Studiometa\Foehn\Attributes\AsTwigExtension;
use Studiometa\Foehn\Contracts\ImageTransformer;
use Timber\Image;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Asks the configured transformer for a size, from a template.
 *
 * ```twig
 * <img src="{{ image_url(post.thumbnail, { w: 400, h: 267, fit: 'crop' }) }}" />
 * <img src="{{ image_url(post.thumbnail, { w: 800, fm: 'webp' }) }}" />
 * ```
 *
 * A template says what size it wants, never who produces it. With no transformer
 * configured the source URL comes back and the page still renders — which is what
 * makes this safe to write everywhere. An image of a type the transformer cannot
 * read, such as an SVG or a GIF, also gets its source URL.
 */
#[AsTwigExtension]
final class ImageExtension extends AbstractExtension
{
    public function __construct(
        private readonly ImageTransformer $transformer,
    ) {}

    /**
     * @return list<TwigFunction>
     */
    public function getFunctions(): array
    {
        return [new TwigFunction('image_url', $this->url(...))];
    }

    /**
     * @param Image|string|null $image A Timber image, or a URL
     * @param array<string, string|int> $transform
     */
    public function url(Image|string|null $image, array $transform = []): string
    {
        $src = $image instanceof Image ? $image->src() : (string) $image;

        if ($src === '') {
            return '';
        }

        if (!$this->transformer->supports($this->mimeType($image, $src))) {
            return $src;
        }

        return $this->transformer->url($src, $transform);
    }

    /**
     * The media type of the attachment, or else the type of the file extension.
     *
     * A plain URL has no attachment, so its extension is the only information.
     * An unknown type is an empty string, which no transformer supports: the
     * original URL is a slower page, never a broken image.
     */
    private function mimeType(Image|string|null $image, string $src): string
    {
        if ($image instanceof Image && $image->post_mime_type) {
            return $image->post_mime_type;
        }

        $type = wp_check_filetype((string) parse_url($src, PHP_URL_PATH))['type'];

        return is_string($type) ? $type : '';
    }
}
