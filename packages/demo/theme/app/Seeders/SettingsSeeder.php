<?php

declare(strict_types=1);

namespace Demo\Seeders;

use PLL_MO;
use RuntimeException;
use Studiometa\Foehn\Attributes\AsSeeder;
use Studiometa\Foehn\Contracts\SeederInterface;
use WP_Post;

/**
 * The site options: title, front page, permalinks, timezone and the theme settings,
 * and the French tagline.
 *
 * Runs after PageSeeder, whose Home page becomes the front page.
 */
#[AsSeeder(order: 50, description: 'Site title, front page, permalinks, timezone and theme settings')]
final class SettingsSeeder implements SeederInterface
{
    /** The tagline, and its French translation, which /fr/ shows. */
    private const array TAGLINE = [
        'en' => 'Architecture, portrait and still-life photography. Strasbourg.',
        'fr' => 'Photographie d’architecture, de portrait et de nature morte. Strasbourg.',
    ];

    public function run(): void
    {
        $home = get_page_by_path('home');

        if ($home === null) {
            throw new RuntimeException('the Home page does not exist. Run PageSeeder first.');
        }

        $journal = get_page_by_path('journal');

        update_option('blogname', 'Føhn');
        update_option('blogdescription', self::TAGLINE['en']);
        update_option('show_on_front', 'page');
        update_option('page_on_front', $home->ID);
        update_option('page_for_posts', $journal instanceof WP_Post ? $journal->ID : 0);
        update_option('permalink_structure', '/%postname%/');
        // The studio is in Strasbourg. A cron expression of Demo\Jobs runs in this
        // timezone, not in UTC.
        update_option('timezone_string', 'Europe/Paris');
        update_option('demo_contact_email', 'studio@foehn.test');
        // On, because the public demo has to say that it is one.
        update_option('demo_show_banner', true);
        update_option(
            'demo_banner_text',
            'A demonstration of the Føhn framework. The photographer, the clients and the testimonials are invented.',
        );
        // The French text of the translatable banner, which /fr/ shows.
        update_option(
            'demo_banner_text_fr',
            'Une démonstration du framework Føhn. La photographe, les clients et les témoignages sont inventés.',
        );
        update_option('demo_posts_per_archive', 3);
        // The Customizer sections, Demo\Settings\StudioSettings and IdentitySettings.
        update_option('demo_studio_address', "12 rue des Photographes\n67000 Strasbourg");
        update_option('demo_studio_phone', '+33 3 88 00 00 00');
        update_option('demo_instagram', 'https://www.instagram.com/');

        // Polylang translates the tagline as one of its strings, which it keeps for each
        // language in the term of the language.
        $french = PLL()->model->get_language('fr');

        if ($french === false) {
            throw new RuntimeException('the French language does not exist. Run LanguageSeeder first.');
        }

        $strings = new PLL_MO();
        $strings->import_from_db($french);
        $strings->add_entry($strings->make_entry(self::TAGLINE['en'], self::TAGLINE['fr']));
        $strings->export_to_db($french);

        // Polylang caches the front page and the posts page of each language.
        PLL()->model->languages->clean_cache();

        flush_rewrite_rules(false);
    }
}
