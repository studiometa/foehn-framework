<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Images;

use Studiometa\Foehn\Attributes\AsFilter;
use Studiometa\Foehn\Contracts\ImageTransformer;
use WP_HTML_Tag_Processor;

/**
 * Sizes the images inside rendered content with the configured transformer,
 * rather than with the files WordPress cut at upload time.
 *
 * A template asks for a size and gets one. An image pasted into the editor does
 * not: WordPress writes whatever intermediate sizes were registered the day it
 * was uploaded, lists them in the attachment's metadata, and builds `srcset`
 * from that list forever after. Which is a problem in three ways, and the third
 * is the one that bites.
 *
 * The sizes are decided years before the design that displays them. Registering
 * a new one does nothing for images already in the library. And the metadata is
 * a *claim*, not a fact — it survives the files it names. Delete them, migrate
 * without them, change the upload directory, and `srcset` goes on advertising
 * widths that 404, which no page ever reports and no editor can see.
 *
 * A transformer answers from the original instead, at any width, on demand. So
 * every candidate here is derived from the original: nothing is claimed that
 * cannot be produced, and the intermediate files stop mattering — a site can
 * stop generating them entirely.
 *
 * Opt-in, in `foehn.config.php`, and inert with no transformer configured:
 * `NullTransformer` returns the URL it was given, so every candidate would be
 * the same image and this leaves the tag alone.
 *
 * ```php
 * hooks: [ContentImageHooks::class]
 * ```
 *
 * @see ImageCacheHooks for the other half — forgetting transforms when the
 *      original changes.
 */
final readonly class ContentImageHooks
{
    /**
     * The widths offered to the browser, before the original's own width caps
     * them.
     *
     * A ladder rather than a computed series: these are the widths a layout
     * actually resolves to across phones, tablets and desktops at one and two
     * times density, and they sit on the 100px grid `GlideConfig` snaps to, so
     * a request lands on a cache entry instead of beside one.
     */
    public const array WIDTHS = [400, 800, 1200, 1600, 2000, 2400];

    public function __construct(
        private ImageTransformer $transformer,
    ) {}

    /**
     * Rewrite one `<img>` from the rendered content.
     *
     * `wp_content_img_tag` and not `wp_calculate_image_srcset`, which is the
     * hook this looks like it wants: that one returns early when the metadata
     * lists no sizes, so on exactly the images this exists to repair — the ones
     * whose intermediate files are gone — it never runs at all.
     *
     * @param string $tag          The tag as WordPress has it, srcset included.
     * @param string $context      Which filter is asking. Unused; part of the signature.
     * @param int    $attachmentId 0 when the image is not in the library.
     */
    #[AsFilter('wp_content_img_tag', acceptedArgs: 3)]
    public function rewrite(string $tag, string $context, int $attachmentId): string
    {
        $attributes = $this->attributes($attachmentId);

        if ($attributes === null) {
            return $tag;
        }

        return $this->apply($tag, $attributes);
    }

    /**
     * What one attachment should be served as, or null to leave it alone.
     *
     * Public because it is the whole of the decision, and a template that
     * builds its own `<img>` wants the same answer this filter does — without
     * having to own a ladder of its own.
     *
     * @return array{src: string, srcset: string, sizes: string}|null
     */
    public function attributes(int $attachmentId): ?array
    {
        if ($attachmentId <= 0) {
            // Not an attachment: nothing names an original, so there is nothing
            // to derive a size from. An image hotlinked into the editor stays as
            // it was written.
            return null;
        }

        // A type the transformer cannot read keeps the tag WordPress wrote: an
        // SVG would get a URL that 404s, and an animated GIF would stop moving.
        if (!$this->transformer->supports((string) get_post_mime_type($attachmentId))) {
            return null;
        }

        $source = wp_get_attachment_url($attachmentId);

        if (!is_string($source) || $source === '') {
            return null;
        }

        $candidates = Srcset::candidates($this->transformer, $source, self::WIDTHS, $this->naturalWidth($attachmentId));

        // A transformer that will not produce a size hands back the URL it was
        // given, and that candidate is dropped. With no candidate left — which is
        // what happens under `NullTransformer` — the tag stays as it was.
        if ($candidates === []) {
            return null;
        }

        $widest = max(array_keys($candidates));

        return [
            // `src` is what a browser without `srcset` support uses, and what
            // every crawler and mail client reads. It is also the attribute that
            // carries the fault this class exists for — WordPress points it at
            // an intermediate file, which is the file that may be missing.
            // Pointing it at a transform of the original is what makes a broken
            // image whole.
            'src' => $candidates[$widest],
            'srcset' => Srcset::attribute($candidates),
            'sizes' => sprintf('(max-width: %1$dpx) 100vw, %1$dpx', $widest),
        ];
    }

    /**
     * The width of the original, or null when the metadata has none.
     *
     * The ladder is not cut at this width: `Srcset` asks for `fit=max`, which
     * never enlarges the original, and advertises each file at its real width. An
     * image smaller than every rung of the ladder is one candidate at its own
     * width, so a 320px logo is still served through the transformer.
     */
    private function naturalWidth(int $attachmentId): ?int
    {
        $metadata = wp_get_attachment_metadata($attachmentId);

        // The stub types this as an array that always carries a width. Neither
        // half holds: the function returns `false` for an attachment with no
        // metadata, and the array is missing `width` for anything that is not an
        // image. Both are ordinary, and both are why this is guarded.
        $natural = is_array($metadata) ? (int) ($metadata['width'] ?? 0) : 0;

        // No metadata at all is not a reason to refuse to size the image: the
        // ladder stands, and the transformer's own bounds are what stop it.
        return $natural > 0 ? $natural : null;
    }

    /**
     * Write the attributes onto the tag.
     *
     * `WP_HTML_Tag_Processor` and not a regular expression: `srcset` holds
     * commas and URLs hold everything, and an attribute rewritten by pattern is
     * how a stray quote in a filename becomes broken markup on a page nobody
     * looks at.
     *
     * @param array{src: string, srcset: string, sizes: string} $attributes
     */
    private function apply(string $tag, array $attributes): string
    {
        $processor = new WP_HTML_Tag_Processor($tag);

        if (!$processor->next_tag(['tag_name' => 'img'])) {
            return $tag;
        }

        $processor->set_attribute('src', $attributes['src']);
        $processor->set_attribute('srcset', $attributes['srcset']);

        // Only when WordPress has not already worked one out. It computes
        // `sizes` from the tag's own width and the theme's filters, and knows
        // more about the layout than this does.
        if (!is_string($processor->get_attribute('sizes'))) {
            $processor->set_attribute('sizes', $attributes['sizes']);
        }

        return $processor->get_updated_html();
    }
}
