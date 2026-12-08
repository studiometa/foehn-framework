<?php

declare(strict_types=1);

namespace Demo\Seeders;

use RuntimeException;
use Studiometa\Foehn\Attributes\AsSeeder;
use Studiometa\Foehn\Contracts\SeederInterface;

/**
 * English and French with Polylang, and the content types Polylang translates.
 *
 * Runs first: the other seeders write each post and term in English and in French,
 * and link the two, so the languages must exist before them. Content an earlier
 * seed wrote without a language gets English, the default language.
 */
#[AsSeeder(order: 5, description: 'English and French with Polylang')]
final class LanguageSeeder implements SeederInterface
{
    /** Code, locale and name of each language, the default one first. */
    private const array LANGUAGES = [
        ['slug' => 'en', 'locale' => 'en_US', 'name' => 'English'],
        ['slug' => 'fr', 'locale' => 'fr_FR', 'name' => 'Français'],
    ];

    /**
     * The post types and taxonomies of the theme and of foehn-places that have one
     * post or term for each language. Posts, pages, categories and tags always do.
     */
    private const array POST_TYPES = ['project', 'testimonial', 'place'];

    private const array TAXONOMIES = ['project_category', 'project_tag', 'place_type', 'venue_region'];

    public function run(): void
    {
        if (!function_exists('PLL')) {
            throw new RuntimeException('Polylang is not active. Run `wp plugin activate polylang` first.');
        }

        $model = PLL()->model;

        foreach (self::LANGUAGES as $order => $language) {
            if ($model->languages->get($language['slug'])) {
                continue;
            }

            $model->languages->add([...$language, 'term_group' => $order, 'no_default_cat' => true]);
        }

        // Polylang saves its options at shutdown.
        $model->options->set('post_types', self::POST_TYPES);
        $model->options->set('taxonomies', self::TAXONOMIES);
        // The French home page is /fr/, not /fr/accueil/.
        $model->options->set('redirect_lang', true);
        // Polylang caches the list of translated types for the request, before the
        // options above changed it.
        $model->languages->clean_cache();

        $model->set_language_in_mass();
    }
}
