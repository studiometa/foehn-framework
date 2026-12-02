<?php

declare(strict_types=1);

namespace Demo\Migrations;

use PLL_OLT_Manager;
use Polylang;
use RuntimeException;
use Studiometa\Foehn\Contracts\MigratesUp;
use Studiometa\Foehn\Contracts\SeederInterface;
use Studiometa\Foehn\PageCache\Purger;
use Studiometa\Foehn\Seeders\SeederCatalog;
use Tempest\Container\Container;

/**
 * Brings a demo seeded before this release to the content of this release.
 *
 * The content of this release is the French translation of the demo: each page,
 * project, press quote, journal post, testimonial and venue in English and in French,
 * linked as translations, and the header, footer and legal menus in each language,
 * with a Venues item. The seeders write all of it, and they find what they wrote by
 * slug or by meta. So this migration runs them all again, in the order of
 * `wp foehn seed`: they update the content that the volume has, and add the content
 * that it does not have.
 *
 * Steps:
 *
 * 1. Activate Polylang, if it is not active. LanguageSeeder needs it. Polylang starts
 *    on `plugins_loaded`, which has run before a migration runs. So when this step
 *    activates it, it also starts it. Production has Polylang active since the
 *    Polylang adapter (#349), so there this step does nothing.
 * 2. Run every seeder, with the page cache paused. The seeders write each page,
 *    post, term and menu again, and each write purges pages. The pause turns those
 *    purges into one flush of the whole cache when the seeders end, also when one
 *    of them fails.
 * 3. Delete the rewrite rules, so the next request builds them again. Polylang adds
 *    the rules of /fr/.
 *
 * `database/restore-media.php` does not run. The translations use the attachments
 * that the volume already has, because an attachment has no language. And a seeder
 * that adds an attachment writes its file.
 *
 * Idempotent: a second run writes the same content again. On a new volume, the
 * entrypoint seeds the current content, and this migration then changes nothing.
 */
final class AddFrenchTranslation implements MigratesUp
{
    private const string POLYLANG = 'polylang/polylang.php';

    public string $name = '2026-12-01_add_french_translation';

    public function __construct(
        private readonly SeederCatalog $seeders,
        private readonly Container $container,
        private readonly Purger $purger,
    ) {}

    public function up(): void
    {
        $this->activatePolylang();

        $this->purger->pause($this->seed(...));

        // Not flush_rewrite_rules(). Polylang adds /fr/ to the rules of the post
        // types it translates, and it reads that list at `init`, before LanguageSeeder
        // added the projects, testimonials and venues to it. Rules built in this
        // process have no /fr/ for a single project. Without the option, WordPress
        // builds the rules again on the next request, with the new list.
        delete_option('rewrite_rules');
    }

    private function seed(): void
    {
        foreach ($this->seeders->all() as $seeder) {
            /** @var SeederInterface $instance */
            $instance = $this->container->get($seeder['className']);
            $instance->run();
        }
    }

    private function activatePolylang(): void
    {
        if (function_exists('PLL')) {
            return;
        }

        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        $result = activate_plugin(self::POLYLANG);

        if (is_wp_error($result)) {
            throw new RuntimeException('Polylang could not be activated: ' . $result->get_error_message());
        }

        // What `plugins_loaded` and the definition of the language do on a request
        // that starts with Polylang active. Until the second, Polylang stops every
        // translation file from loading, and the French pages would get English
        // strings.
        new Polylang()->init();
        PLL_OLT_Manager::instance()->load_textdomains();
    }
}
