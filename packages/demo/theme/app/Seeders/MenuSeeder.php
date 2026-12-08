<?php

declare(strict_types=1);

namespace Demo\Seeders;

use RuntimeException;
use Studiometa\Foehn\Attributes\AsSeeder;
use Studiometa\Foehn\Contracts\SeederInterface;

/**
 * The header, footer and legal menus, in English and in French, assigned to the
 * locations that the theme's #[AsMenu] classes register.
 *
 * A menu is found by name, and its items are written again on every run, so a
 * second run gives the same menu and no duplicate items. The English menus are the
 * menus of the locations, and Polylang shows the French ones on the French pages.
 * Runs after SettingsSeeder, because the URLs depend on the permalink structure.
 */
#[AsSeeder(order: 60, description: 'The header, footer and legal menus')]
final class MenuSeeder implements SeederInterface
{
    /** The label of each item, in each language. */
    private const array LABELS = [
        'en' => ['Projects', 'Venues', 'Journal', 'About', 'Legal'],
        'fr' => ['Projets', 'Lieux', 'Carnet', 'À propos', 'Mentions légales'],
    ];

    /** The page of each language behind the Journal, About and Legal items. */
    private const array PAGES = [
        'en' => ['journal', 'about', 'legal'],
        'fr' => ['carnet', 'a-propos', 'mentions-legales'],
    ];

    public function run(): void
    {
        $menus = [];

        foreach (self::LABELS as $language => [$projects, $venues, $journal, $about, $legal]) {
            [$journalUrl, $aboutUrl, $legalUrl] = array_map(static fn(string $slug): string => self::inLanguage(
                self::pageUrl($slug),
                $language,
            ), self::PAGES[$language]);
            // The archives of the projects and of the place locator, which foehn-places
            // registers under the slug of places.config.php.
            $projectsUrl = self::inLanguage((string) get_post_type_archive_link('project'), $language);
            $venuesUrl = self::inLanguage((string) get_post_type_archive_link('place'), $language);

            $items = [
                'header' => [
                    [$projects, $projectsUrl],
                    [$venues,   $venuesUrl],
                    [$journal,  $journalUrl],
                    [$about,    $aboutUrl],
                ],
                'footer' => [
                    [$projects, $projectsUrl],
                    [$venues,   $venuesUrl],
                    [$journal,  $journalUrl],
                    [$about,    $aboutUrl],
                ],
                'legal' => [[$legal, $legalUrl]],
            ];

            foreach ($items as $location => $menuItems) {
                $menus[$location][$language] = self::writeMenu($location, $language, $menuItems);
            }
        }

        $locations = get_theme_mod('nav_menu_locations') ?: [];
        // Polylang reads the menu of each language from its `nav_menus` option, and
        // saves its options at shutdown.
        $polylang = PLL()->model->options->get('nav_menus');
        $theme = (string) get_option('stylesheet');

        foreach ($menus as $location => $ids) {
            $locations[$location] = $ids['en'];
            $polylang[$theme][$location] = $ids;
        }

        set_theme_mod('nav_menu_locations', $locations);
        PLL()->model->options->set('nav_menus', $polylang);
    }

    /**
     * The URL of a page PageSeeder wrote.
     */
    private static function pageUrl(string $slug): string
    {
        $page = get_page_by_path($slug);

        if ($page === null) {
            throw new RuntimeException("the {$slug} page does not exist. Run PageSeeder first.");
        }

        return get_permalink($page);
    }

    /**
     * A URL in a language: /fr/venues/ in French.
     *
     * WP-CLI has no current language, so Polylang does not add the language to the
     * links it gives here.
     */
    private static function inLanguage(string $url, string $language): string
    {
        $model = PLL()->model->get_language($language);

        if ($model === false) {
            throw new RuntimeException("the {$language} language does not exist. Run LanguageSeeder first.");
        }

        return PLL()->links_model->switch_language_in_link($url, $model);
    }

    /**
     * @param list<array{string, string}> $items Label and URL of each item
     * @return int The menu id
     */
    private static function writeMenu(string $location, string $language, array $items): int
    {
        // The English menus keep the names of the first seed.
        $name = 'Demo ' . $location . ($language === 'en' ? '' : " ({$language})");
        $term = wp_get_nav_menu_object($name) ?: wp_create_nav_menu($name);

        if (is_wp_error($term)) {
            throw new RuntimeException("could not create the {$name} menu: " . $term->get_error_message());
        }

        $menuId = is_object($term) ? $term->term_id : $term;

        foreach (wp_get_nav_menu_items($menuId) ?: [] as $item) {
            wp_delete_post($item->ID, true);
        }

        foreach ($items as [$label, $url]) {
            wp_update_nav_menu_item($menuId, 0, [
                'menu-item-title' => $label,
                'menu-item-url' => $url,
                'menu-item-status' => 'publish',
            ]);
        }

        return $menuId;
    }
}
