<?php

declare(strict_types=1);

namespace Demo\Models;

use Studiometa\Foehn\Attributes\AsTimberModel;
use Studiometa\Foehn\Data\LinkData;
use Timber\Image;

/**
 * A photograph of the media library, as Timber builds it.
 *
 * #[AsTimberModel] maps an existing post type to a class, here `attachment`, which is
 * not a post type the theme registers. Every attachment Timber builds is then a
 * Photograph: `post.thumbnail`, `Timber::get_post()` and the gallery of a project.
 *
 * The map replaces Timber's own choice between Image and Attachment, so a PDF is a
 * Photograph too. The demo has one PDF, and nothing builds it through Timber.
 */
#[AsTimberModel('attachment')]
final class Photograph extends Image
{
    /**
     * The photographer and the page to credit them with, as MediaSeeder stored them.
     *
     * The Unsplash licence asks that the photographer be named, so the template prints
     * this under every plate.
     */
    public function credit(): ?LinkData
    {
        $name = $this->meta('credit_photographer');

        if (!is_string($name) || $name === '') {
            return null;
        }

        $url = $this->meta('credit_url');

        return new LinkData(url: is_string($url) ? $url : '', title: $name);
    }

    /** The post meta that Demo\Jobs\MeasurePlaceholderColorHandler writes. */
    public const string PLACEHOLDER_COLOR = 'placeholder_color';

    /**
     * The average colour of the photograph, as `#rrggbb`, or null before the job has
     * measured it. The lazy Figure shows it until the file loads.
     */
    public function placeholderColor(): ?string
    {
        $color = $this->meta(self::PLACEHOLDER_COLOR);

        return is_string($color) && preg_match('/^#[0-9a-f]{6}$/', $color) === 1 ? $color : null;
    }

    /**
     * The transform of the plate at a width: 3:4 standing, 3:2 lying down, in WebP.
     *
     * photograph.twig gives it to `image_url()` for the URL of the template, which
     * FigureGlide then sizes to the plate.
     *
     * @return array{w: int, h: int, fit: string, fm: string}
     */
    public function plate(int $width): array
    {
        $ratio = $this->orientation() === 'portrait' ? 4 / 3 : 2 / 3;

        return ['w' => $width, 'h' => (int) round($width * $ratio), 'fit' => 'crop', 'fm' => 'webp'];
    }

    /**
     * Portrait or landscape, which decides the ratio of the plate.
     */
    public function orientation(): string
    {
        return ($this->height() ?? 0) > ($this->width() ?? 0) ? 'portrait' : 'landscape';
    }
}
