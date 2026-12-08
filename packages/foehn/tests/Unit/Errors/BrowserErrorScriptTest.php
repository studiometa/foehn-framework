<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ErrorsConfig;
use Studiometa\Foehn\Errors\BrowserErrorScript;

describe('BrowserErrorScript', function () {
    beforeEach(function () {
        wp_stub_reset();
        $this->theme = sys_get_temp_dir() . '/foehn-browser-script-' . bin2hex(random_bytes(4));
        mkdir($this->theme . '/dist/.vite', 0o775, true);
        $GLOBALS['wp_stub_template_directory'] = $this->theme;
        $GLOBALS['wp_stub_home_url'] = 'https://site.test';
    });

    afterEach(function () {
        foreach (['/dist/.vite/manifest.json', '/dist/hot'] as $file) {
            is_file($this->theme . $file) && unlink($this->theme . $file);
        }

        rmdir($this->theme . '/dist/.vite');
        rmdir($this->theme . '/dist');
        rmdir($this->theme);
        wp_stub_reset();
    });

    it('prints nothing and adds no action when browser errors are not recorded', function () {
        new BrowserErrorScript(new ErrorsConfig(recordBrowserErrors: false))->register();

        expect(wp_stub_get_calls('add_action'))->toBe([]);
    });

    it('prints the collector early in wp_head, with the endpoint and the build id', function () {
        file_put_contents($this->theme . '/dist/.vite/manifest.json', '{"app.js":{"file":"app-1.js","isEntry":true}}');

        new BrowserErrorScript(new ErrorsConfig(recordBrowserErrors: true))->register();

        $action = wp_stub_get_calls('add_action')[0]['args'];

        expect($action['hook'])->toBe('wp_head');
        expect($action['priority'])->toBe(1);

        ob_start();
        $action['callback']();
        $html = (string) ob_get_clean();

        $tag = wp_stub_get_calls('wp_print_inline_script_tag')[0]['args'];

        expect($tag['attributes'])->toBe([
            'id' => 'foehn-browser-errors',
            'data-endpoint' => 'https://site.test/wp-json/foehn/v1/browser-errors',
            'data-build' => substr(hash('xxh128', '{"app.js":{"file":"app-1.js","isEntry":true}}'), 0, 8),
        ]);
        expect($tag['data'])->toStartWith('(function (script) {');
        expect($tag['data'])->not->toContain('Føhn — the browser error collector');
        expect($html)->toContain('<script id="foehn-browser-errors"');
    });

    it('prints nothing while the Vite dev server runs', function () {
        file_put_contents($this->theme . '/dist/hot', 'https://localhost:5173');

        new BrowserErrorScript(new ErrorsConfig(recordBrowserErrors: true))->print();

        expect(wp_stub_get_calls('wp_print_inline_script_tag'))->toBe([]);
    });
});
