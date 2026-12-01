<?php

declare(strict_types=1);

namespace Demo\Hooks;

use Demo\Settings\ThemeSettings;
use Studiometa\Foehn\Attributes\AsAction;
use Studiometa\Foehn\Attributes\AsFilter;
use Studiometa\Foehn\Settings\Settings;

final class ThemeHooks
{
    #[AsAction('after_setup_theme')]
    public function setupTheme(): void
    {
        // The strings of the templates and classes, in `languages/<locale>.mo`. With
        // Polylang, the locale is the language of the page.
        load_theme_textdomain('demo-theme', get_template_directory() . '/languages');

        add_theme_support('post-thumbnails');
        add_theme_support('title-tag');
        add_theme_support('html5', [
            'search-form',
            'comment-form',
            'comment-list',
            'gallery',
            'caption',
            'style',
            'script',
        ]);
        add_theme_support('responsive-embeds');
        add_theme_support('wp-block-styles');
        add_theme_support('editor-styles');
    }

    /**
     * The projects index is a curated sequence, so it follows menu_order rather than
     * the date a series happened to be published.
     *
     * Defaults, not overrides. Setting these unconditionally is what made the archive's
     * own sort and per-page controls do nothing at all: the form put `orderby` in the
     * URL, WordPress read it, and this handler overwrote it a moment later — a control
     * that renders, submits, changes the address bar and has no effect.
     *
     * At priority 20 so `QueryFiltersHook` has already run: it empties a `posts_per_page`
     * outside the allowlist, and this then supplies the default rather than leaving
     * WordPress to fall back to the site option. The default is the "Posts per archive"
     * theme setting, under Appearance.
     */
    #[AsAction('pre_get_posts', priority: 20)]
    public function orderProjects(\WP_Query $query): void
    {
        if (is_admin() || !$query->is_main_query() || !$query->is_post_type_archive('project')) {
            return;
        }

        // The curated sequence, unless the visitor has asked for a sort of their own —
        // in either half of the pair.
        if (!$query->get('orderby') && !$query->get('order')) {
            $query->set('orderby', ['menu_order' => 'ASC', 'date' => 'DESC']);
        }

        // A direction on its own needs a single column to apply to. The multi-key form
        // above carries a direction per key and makes WordPress ignore `order`
        // altogether, so choosing "Ascending" and nothing else would do nothing at all.
        if (!$query->get('orderby')) {
            $query->set('orderby', 'menu_order');
        }

        if (!$query->get('posts_per_page')) {
            $query->set(
                'posts_per_page',
                ThemeSettings::sanitizePostsPerArchive(Settings::get('demo_posts_per_archive')),
            );
        }
    }

    /**
     * The title of the search page and of the 404 page in the language of the page.
     *
     * WordPress writes both in its own text domain, which is English until a
     * language pack of WordPress is installed. The theme has the two strings.
     *
     * @param array<string, string> $parts
     * @return array<string, string>
     */
    #[AsFilter('document_title_parts')]
    public function documentTitle(array $parts): array
    {
        if (is_search()) {
            /* translators: %s: the search query. */
            $parts['title'] = sprintf(__('Search results for “%s”', 'demo-theme'), get_search_query());

            return $parts;
        }

        if (is_404()) {
            $parts['title'] = __('Page not found', 'demo-theme');
        }

        return $parts;
    }

    #[AsFilter('excerpt_length')]
    public function excerptLength(): int
    {
        return 30;
    }

    #[AsFilter('excerpt_more')]
    public function excerptMore(): string
    {
        return '…';
    }
}
