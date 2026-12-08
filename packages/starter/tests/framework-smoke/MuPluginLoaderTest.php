<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Client;
use Studiometa\Foehn\Smoke\Support\Site;

/**
 * A must-use plugin that Composer installs in a folder, loaded by the generated loader.
 *
 * The unit suite runs the loader alone. Only a real WordPress shows that the plugin
 * file runs before `muplugins_loaded`, in the global scope that plugins expect. The
 * check is a web request: WP-CLI loads WordPress inside a function, so a top-level
 * variable of a plugin is never global under `wp eval`.
 */

const MU_PLUGIN_FOLDER = 'web/wp-content/mu-plugins/smoke-mu-plugin';

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');

    mkdir(Site::path(MU_PLUGIN_FOLDER));
    file_put_contents(Site::path(MU_PLUGIN_FOLDER . '/smoke-mu-plugin.php'), <<<'PHP'
        <?php
        $smoke_mu_plugin = did_action('muplugins_loaded') === 0 ? 'before' : 'after';
        add_action('init', static function (): void {
            header('X-Smoke-Mu-Plugin: ' . ($GLOBALS['smoke_mu_plugin'] ?? 'missing'));
        });

        PHP);
});

afterEach(function () {
    if (is_dir(Site::path(MU_PLUGIN_FOLDER))) {
        unlink(Site::path(MU_PLUGIN_FOLDER . '/smoke-mu-plugin.php'));
        rmdir(Site::path(MU_PLUGIN_FOLDER));
    }
});

it('loads a mu-plugin folder before muplugins_loaded, in the global scope', function () {
    $response = Client::get(Site::url() . '/?smoke-mu-plugin=' . bin2hex(random_bytes(4)));

    expect($response->header('x-smoke-mu-plugin'))->toBe('before');
});
