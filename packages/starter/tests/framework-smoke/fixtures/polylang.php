<?php

declare(strict_types=1);

/**
 * Polylang, set up and read for `PolylangTest`, through `wp eval-file`.
 *
 * - `setup`: English (default) and French, `hello-world` in English and its French
 *   translation `bonjour`, `sample-page` in English only, and a `smoke_project` in
 *   each language (the post type of `polylang-post-type.php`). Prints the id of
 *   `hello-world`.
 * - `setting <lang> <translation>`: a translatable setting, `Hello` in English and
 *   the translation in French, read in a language.
 * - `writer`: two draft posts made with `multilingualWriter()`, one for each language and
 *   linked as translations. Prints, as JSON, their languages and what `allTranslations()`
 *   and `translations()` give for the English one. Removes the posts.
 * - `teardown`: removes the French post, the smoke projects and the languages.
 *
 * Prints one line, because `Site::wp()` hands back the last line.
 */

use Studiometa\Foehn\Settings\Setting;
use Studiometa\Foehn\Settings\Settings;

/** @var list<string> $args */
$model = PLL()->model;

switch ($args[0] ?? '') {
    case 'setup':
        foreach ([
            ['English',  'en', 'en_US', 'us'],
            ['Français', 'fr', 'fr_FR', 'fr'],
        ] as [$name, $slug, $locale, $flag]) {
            if ($model->languages->get($slug)) {
                continue;
            }

            $language = [
                'name' => $name,
                'slug' => $slug,
                'locale' => $locale,
                'rtl' => false,
                'term_group' => 0,
                'flag' => $flag,
            ];
            $model->languages->add($language);
        }

        $english = get_page_by_path('hello-world', OBJECT, 'post');
        pll_set_post_language($english->ID, 'en');
        $french = get_page_by_path('bonjour', OBJECT, 'post')?->ID ?? wp_insert_post([
            'post_title' => 'Bonjour',
            'post_name' => 'bonjour',
            'post_status' => 'publish',
            'post_type' => 'post',
        ]);
        pll_set_post_language($french, 'fr');
        pll_save_post_translations(['en' => $english->ID, 'fr' => $french]);
        pll_set_post_language(get_page_by_path('sample-page')->ID, 'en');

        foreach (['en' => 'smoke-project', 'fr' => 'projet-smoke'] as $language => $slug) {
            $project = get_page_by_path($slug, OBJECT, 'smoke_project')?->ID ?? wp_insert_post([
                'post_title' => $slug,
                'post_name' => $slug,
                'post_status' => 'publish',
                'post_type' => 'smoke_project',
            ]);
            pll_set_post_language($project, $language);
        }

        echo $english->ID;
        break;

    case 'setting':
        Settings::register('smoke-texts', ['smoke_tagline' => Setting::string(translatable: true)], stdClass::class);
        update_option('smoke_tagline', 'Hello');
        update_option('smoke_tagline_fr', $args[2] ?? '');
        // WP-CLI runs Polylang as in the admin: the language of a front-end request is set by hand.
        PLL()->curlang = $model->languages->get($args[1] ?? 'en');

        echo Settings::get('smoke_tagline');

        delete_option('smoke_tagline');
        delete_option('smoke_tagline_fr');
        break;

    case 'writer':
        $writer = Studiometa\Foehn\multilingualWriter();
        $multilingual = Studiometa\Foehn\multilingual();
        $ids = [];

        foreach (['en', 'fr'] as $language) {
            $ids[$language] = wp_insert_post(['post_title' => 'Smoke ' . $language, 'post_status' => 'draft']);
            $writer->setLanguage(get_post($ids[$language]), $language);
        }

        $writer->linkTranslations($ids, 'post');
        $english = get_post($ids['en']);

        echo json_encode([
            'ids' => $ids,
            'language' => $multilingual->language(get_post($ids['fr'])),
            'all' => $multilingual->allTranslations($english),
            'published' => $multilingual->translations($english),
        ]);

        foreach ($ids as $id) {
            wp_delete_post($id, true);
        }

        break;

    case 'teardown':
        $french = get_page_by_path('bonjour', OBJECT, 'post');

        if ($french !== null) {
            wp_delete_post($french->ID, true);
        }

        foreach (get_posts([
            'post_type' => 'smoke_project',
            'post_status' => 'any',
            'numberposts' => -1,
            'lang' => '',
        ]) as $project) {
            wp_delete_post($project->ID, true);
        }

        foreach ($model->languages->get_list() as $language) {
            $model->languages->delete($language->term_id);
        }

        echo 'done';
        break;
}
