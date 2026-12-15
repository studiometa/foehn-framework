<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Query;

/**
 * One entry of a {@see Pagination}: a page, or the gap between two pages.
 *
 * The property names are the ones of Timber's pagination (`link`, `title`, `current`),
 * so a pagination component written for `posts.pagination()` reads this object too.
 */
final readonly class PageLink
{
    /**
     * @param int|null $number The page number, or null for an ellipsis.
     * @param string|null $link The URL of the page, or null for an ellipsis. Safe in a
     *                          quoted HTML attribute: the characters that end one are
     *                          percent-encoded.
     * @param string $title The text to show: the page number in the site locale, or `…`.
     * @param bool $current Whether it is the page being looked at.
     */
    public function __construct(
        public ?int $number,
        public ?string $link,
        public string $title,
        public bool $current = false,
    ) {}

    public static function page(int $number, string $link, bool $current = false): self
    {
        return new self($number, $link, self::format($number), $current);
    }

    public static function ellipsis(): self
    {
        return new self(null, null, '…');
    }

    /**
     * Whether this entry stands for the hidden pages between two links.
     */
    public function isEllipsis(): bool
    {
        return $this->number === null;
    }

    private static function format(int $number): string
    {
        return function_exists('number_format_i18n') ? number_format_i18n($number) : (string) $number;
    }
}
