<?php

declare(strict_types=1);

/**
 * WPML, set up and read for `WpmlTest`, through `wp eval-file`.
 *
 * - `setup`: what the setup wizard of WPML does, with the methods the wizard calls:
 *   English as the default language (`finish_step1()`, which also gives English to
 *   the existing content), English and French as the active languages
 *   (`set_active_languages()`), the language in a folder (`language_negotiation_type`
 *   1) and the end of the wizard (`finish_installation()`). Then `hello-world` gets its
 *   French translation `bonjour` (`wpml_set_element_language_details`). Prints the id
 *   of `hello-world`.
 * - `adapter`: the class of the adapter that `multilingual()` gives.
 * - `languages`: `languages()` of the adapter, as JSON.
 * - `translations`: the translations of `hello-world`, as JSON.
 * - `setting <lang> <translation>`: a translatable setting, `Hello` in English and
 *   the translation in French, read in a language.
 * - `index`: the ids of the published posts that the search indexer reads, with the
 *   `lang` value of the adapter for every language, as JSON.
 * - `teardown`: removes the French post and resets the settings of WPML, so that the
 *   next activation starts with the wizard.
 * - `categories`, once WPML is uninstalled: gives `hello-world` back the
 *   `uncategorized` category of the starter, and removes the default categories of
 *   the languages that the wizard added.
 *
 * Prints one line, because `Site::wp()` hands back the last line.
 */

use Studiometa\Foehn\Settings\Setting;
use Studiometa\Foehn\Settings\Settings;

use function Studiometa\Foehn\multilingual;

/** @var list<string> $args */
global $sitepress;

switch ($args[0] ?? '') {
    case 'setup':
        if (!$sitepress->get_setting('setup_complete')) {
            $setup = wpml_get_setup_instance();
            $setup->finish_step1('en');
            $setup->set_active_languages(['en', 'fr']);
            icl_set_setting('language_negotiation_type', 1, true);
            $setup->finish_installation();
        }

        $english = get_page_by_path('hello-world', OBJECT, 'post');
        $french = get_page_by_path('bonjour', OBJECT, 'post')?->ID;

        if ($french === null) {
            do_action('wpml_switch_language', 'fr');
            $french = wp_insert_post([
                'post_title' => 'Bonjour',
                'post_name' => 'bonjour',
                'post_status' => 'publish',
                'post_type' => 'post',
            ]);
            do_action('wpml_switch_language', null);
        }

        do_action('wpml_set_element_language_details', [
            'element_id' => $french,
            'element_type' => 'post_post',
            'trid' => apply_filters('wpml_element_trid', null, $english->ID, 'post_post'),
            'language_code' => 'fr',
            'source_language_code' => 'en',
        ]);

        echo $english->ID;
        break;

    case 'adapter':
        echo multilingual() === null ? 'none' : multilingual()::class;
        break;

    case 'languages':
        echo json_encode(multilingual()?->languages());
        break;

    case 'translations':
        echo json_encode(multilingual()?->translations(get_page_by_path('hello-world', OBJECT, 'post')));
        break;

    case 'setting':
        Settings::register('smoke-texts', ['smoke_tagline' => Setting::string(translatable: true)], stdClass::class);
        update_option('smoke_tagline', 'Hello');
        update_option('smoke_tagline_fr', $args[2] ?? '');
        do_action('wpml_switch_language', $args[1] ?? 'en');

        echo Settings::get('smoke_tagline');

        delete_option('smoke_tagline');
        delete_option('smoke_tagline_fr');
        break;

    case 'index':
        $ids = get_posts([
            'post_type' => 'post',
            'post_status' => 'publish',
            'numberposts' => -1,
            'fields' => 'ids',
            'orderby' => 'ID',
            'order' => 'ASC',
            'lang' => multilingual()?->queryLanguage(null),
            'suppress_filters' => false,
        ]);

        echo json_encode($ids);
        break;

    case 'teardown':
        $french = get_page_by_path('bonjour', OBJECT, 'post');

        if ($french !== null) {
            wp_delete_post($french->ID, true);
        }

        delete_option('icl_sitepress_settings');
        echo 'done';
        break;

    case 'categories':
        // The wizard gives each language its own default category (`uncategorized-en`,
        // `uncategorized-fr`), moves the posts to it and changes `default_category`.
        // Back to the category of the starter, which the other files of the suite link
        // to. Run without WPML, which filters the categories and this option.
        $uncategorized = get_term_by('slug', 'uncategorized', 'category');

        if ($uncategorized instanceof WP_Term) {
            update_option('default_category', $uncategorized->term_id);
            wp_set_post_categories(get_page_by_path('hello-world', OBJECT, 'post')->ID, [$uncategorized->term_id]);

            foreach (get_terms(['taxonomy' => 'category', 'hide_empty' => false]) as $category) {
                if (str_starts_with($category->slug, 'uncategorized-')) {
                    wp_delete_term($category->term_id, 'category');
                }
            }
        }

        echo 'done';
        break;
}
