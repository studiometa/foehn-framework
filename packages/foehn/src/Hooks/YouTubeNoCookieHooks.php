<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Hooks;

use Studiometa\Foehn\Attributes\AsFilter;

/**
 * Replace YouTube embeds with youtube-nocookie.com for GDPR compliance.
 *
 * Applies to:
 * - Post content (the_content)
 * - ACF oEmbed fields (acf/format_value/type=oembed)
 *
 * By default, each `youtube.com/embed` in the text changes, also in a link or
 * in plain text. With `onlyIframes: true`, only the `<iframe>` tags change:
 *
 * ```php
 * new YouTubeNoCookieHooks(onlyIframes: true)
 * ```
 */
final readonly class YouTubeNoCookieHooks
{
    /**
     * @param bool $onlyIframes Change the URLs in `<iframe>` tags only.
     */
    public function __construct(
        public bool $onlyIframes = false,
    ) {}

    /**
     * Replace youtube.com/embed with youtube-nocookie.com/embed in content.
     */
    #[AsFilter('the_content')]
    public function replaceInContent(string $content): string
    {
        return $this->replaceYouTubeUrls($content);
    }

    /**
     * Replace youtube.com/embed with youtube-nocookie.com/embed in ACF oEmbed fields.
     */
    #[AsFilter('acf/format_value/type=oembed')]
    public function replaceInAcfOembed(string $value): string
    {
        return $this->replaceYouTubeUrls($value);
    }

    /**
     * Perform the URL replacement.
     */
    private function replaceYouTubeUrls(string $content): string
    {
        if (!$this->onlyIframes) {
            return self::replace($content);
        }

        return (
            preg_replace_callback(
                '/<iframe\b[^>]*>/i',
                static fn(array $match): string => self::replace($match[0]),
                $content,
            ) ?? $content
        );
    }

    private static function replace(string $text): string
    {
        return str_replace('youtube.com/embed', 'youtube-nocookie.com/embed', $text);
    }
}
