<?php

declare(strict_types=1);

use Studiometa\Foehn\Assets\ViteManifest;

/**
 * The class reads files, so the tests write them: a manifest and a hot file are the
 * two inputs, and which one exists is the whole behaviour.
 */
describe('ViteManifest', function () {
    beforeEach(function () {
        wp_stub_reset();

        $this->dist = sys_get_temp_dir() . '/foehn-vite-' . uniqid();
        $this->uri = 'https://example.test/wp-content/themes/theme/dist';

        mkdir($this->dist . '/.vite', 0o777, true);

        $this->writeManifest = function (array $manifest): void {
            file_put_contents($this->dist . '/.vite/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        };

        // The shape Vite actually emits: a stylesheet entry, and a script entry that
        // carries the CSS it imported.
        ($this->writeManifest)([
            'assets/css/app.css' => [
                'file' => 'assets/app-abc123.css',
                'src' => 'assets/css/app.css',
                'isEntry' => true,
            ],
            'assets/js/app.js' => [
                'file' => 'assets/app-def456.js',
                'src' => 'assets/js/app.js',
                'isEntry' => true,
                'css' => ['assets/app-imported-789.css'],
            ],
        ]);

        $this->manifest = fn(): ViteManifest => new ViteManifest($this->dist, $this->uri);
        $this->calls = fn(string $name): array => array_values(array_filter(
            $GLOBALS['wp_stub_calls'] ?? [],
            fn(array $call): bool => $call['function'] === $name,
        ));
    });

    afterEach(function () {
        array_map('unlink', glob($this->dist . '/.vite/*') ?: []);
        array_map('unlink', glob($this->dist . '/*') ?: []);
        @rmdir($this->dist . '/.vite');
        @rmdir($this->dist);
    });

    it('gives a build id from the manifest, and the dist URI', function () {
        $contents = (string) file_get_contents($this->dist . '/.vite/manifest.json');

        expect(($this->manifest)()->buildId())->toBe(substr(hash('xxh128', $contents), 0, 8));
        expect(($this->manifest)()->distUri())->toBe($this->uri . '/');

        unlink($this->dist . '/.vite/manifest.json');

        expect(($this->manifest)()->buildId())->toBeNull();
    });

    it('enqueues a stylesheet entry', function () {
        ($this->manifest)()->enqueue('assets/css/app.css', handle: 'theme-styles');

        $styles = ($this->calls)('wp_enqueue_style');

        expect($styles)->toHaveCount(1);
        expect($styles[0]['args']['src'])->toBe($this->uri . '/assets/app-abc123.css');
        expect(($this->calls)('wp_enqueue_script'))->toHaveCount(0);
    });

    it('enqueues a script entry', function () {
        ($this->manifest)()->enqueue('assets/js/app.js', handle: 'theme-app', inFooter: true);

        $scripts = ($this->calls)('wp_enqueue_script');

        expect($scripts)->toHaveCount(1);
        expect($scripts[0]['args']['handle'])->toBe('theme-app');
        expect($scripts[0]['args']['src'])->toBe($this->uri . '/assets/app-def456.js');
        expect($scripts[0]['args']['in_footer'])->toBeTrue();
    });

    it('enqueues the CSS a script entry imported', function () {
        ($this->manifest)()->enqueue('assets/js/app.js', handle: 'theme-app');

        $styles = ($this->calls)('wp_enqueue_style');

        // The failure this exists to stop: enqueue the JS, miss the `css` array, and
        // the page loads with no styles and no error anywhere.
        expect($styles)->toHaveCount(1);
        expect($styles[0]['args']['src'])->toBe($this->uri . '/assets/app-imported-789.css');
    });

    it('serves an ES module tag, which core will not do on its own', function () {
        $manifest = ($this->manifest)();
        $manifest->enqueue('assets/js/app.js', handle: 'theme-app');

        // WP_Scripts reads `strategy`, `before`, `after` and `data` — never `type` —
        // so wp_script_add_data($handle, 'type', 'module') is silently ignored and
        // the browser refuses the file as a classic script.
        $tag = $manifest->moduleTag('<script src="app.js" id="theme-app"></script>', 'theme-app', 'app.js');

        expect($tag)->toContain('type="module"');
    });

    it('leaves other handles alone', function () {
        $manifest = ($this->manifest)();
        $manifest->enqueue('assets/js/app.js', handle: 'theme-app');

        $original = '<script src="jquery.js" id="jquery-js"></script>';

        expect($manifest->moduleTag($original, 'jquery', 'jquery.js'))->toBe($original);
    });

    it('does nothing for an entry the build does not have', function () {
        ($this->manifest)()->enqueue('assets/js/missing.js', handle: 'nope');

        expect(($this->calls)('wp_enqueue_script'))->toHaveCount(0);
        expect(($this->calls)('wp_enqueue_style'))->toHaveCount(0);
    });

    it('reports that a build was found', function () {
        expect(($this->manifest)()->exists())->toBeTrue();
        expect(($this->manifest)()->isDevServer())->toBeFalse();
    });

    it('does nothing at all without a build', function () {
        $manifest = new ViteManifest($this->dist . '/absent', $this->uri);

        $manifest->enqueue('assets/js/app.js', handle: 'theme-app');

        expect($manifest->exists())->toBeFalse();
        expect(($this->calls)('wp_enqueue_script'))->toHaveCount(0);
    });

    it('lists the entries the build declares', function () {
        ($this->writeManifest)([
            'assets/js/app.js' => [
                'file' => 'assets/app-def456.js',
                'isEntry' => true,
                'css' => ['assets/app-imported-789.css'],
            ],
            // A shared chunk is in the manifest too, and is not something to enqueue.
            '_vendor-123.js' => ['file' => 'assets/vendor-123.js'],
        ]);

        expect(($this->manifest)()->entries())->toBe([
            ['entry' => 'assets/js/app.js', 'file' => 'assets/app-def456.js', 'css' => ['assets/app-imported-789.css']],
        ]);
        expect(($this->manifest)()->devServer())->toBeNull();
    });

    it('lists no entries without a build', function () {
        expect(new ViteManifest($this->dist . '/absent', $this->uri)->entries())->toBe([]);
    });

    describe('preloadFonts()', function () {
        beforeEach(function () {
            // The shape Vite writes for a CSS entry that imports fonts: the built files
            // in `assets`, and one manifest key per font, its source path.
            ($this->writeManifest)([
                'assets/css/app.css' => [
                    'file' => 'assets/app-abc123.css',
                    'src' => 'assets/css/app.css',
                    'isEntry' => true,
                    'assets' => [
                        'assets/din-regular-aaa111.woff2',
                        'assets/din-regular-bbb222.woff',
                        'assets/din-bold-ccc333.woff2',
                        'assets/hero-ddd444.jpg',
                    ],
                ],
                'assets/js/app.js' => [
                    'file' => 'assets/app-def456.js',
                    'src' => 'assets/js/app.js',
                    'isEntry' => true,
                    'imports' => ['_shared-eee555.js'],
                ],
                // A chunk that imports the entry back, as Vite chunks do.
                '_shared-eee555.js' => [
                    'file' => 'assets/shared-eee555.js',
                    'imports' => ['assets/js/app.js'],
                    'assets' => ['assets/din-italic-fff666.woff2'],
                ],
                'assets/fonts/din-regular.woff2' => [
                    'file' => 'assets/din-regular-aaa111.woff2',
                    'src' => 'assets/fonts/din-regular.woff2',
                ],
                'assets/fonts/din-regular.woff' => [
                    'file' => 'assets/din-regular-bbb222.woff',
                    'src' => 'assets/fonts/din-regular.woff',
                ],
                'assets/fonts/din-bold.woff2' => [
                    'file' => 'assets/din-bold-ccc333.woff2',
                    'src' => 'assets/fonts/din-bold.woff2',
                ],
                'assets/fonts/din-italic.woff2' => [
                    'file' => 'assets/din-italic-fff666.woff2',
                    'src' => 'assets/fonts/din-italic.woff2',
                ],
            ]);

            $this->preloaded = fn(): array => apply_filters('wp_preload_resources', []);
        });

        it('preloads the woff2 fonts of an entry, with their hashed URL', function () {
            ($this->manifest)()->preloadFonts('assets/css/app.css');

            expect(($this->preloaded)())->toBe([
                [
                    'href' => $this->uri . '/assets/din-regular-aaa111.woff2',
                    'as' => 'font',
                    'type' => 'font/woff2',
                    'crossorigin' => 'anonymous',
                ],
                [
                    'href' => $this->uri . '/assets/din-bold-ccc333.woff2',
                    'as' => 'font',
                    'type' => 'font/woff2',
                    'crossorigin' => 'anonymous',
                ],
            ]);
        });

        it('preloads the formats it is given', function () {
            ($this->manifest)()->preloadFonts('assets/css/app.css', formats: ['woff']);

            expect(array_column(($this->preloaded)(), 'href'))->toBe([$this->uri . '/assets/din-regular-bbb222.woff']);
            expect(array_column(($this->preloaded)(), 'type'))->toBe(['font/woff']);
        });

        it('preloads only the fonts whose source file name matches a pattern', function () {
            ($this->manifest)()->preloadFonts('assets/css/app.css', only: ['din-bold.*']);

            expect(array_column(($this->preloaded)(), 'href'))->toBe([$this->uri . '/assets/din-bold-ccc333.woff2']);
        });

        it('preloads the fonts of the chunks an entry imports', function () {
            ($this->manifest)()->preloadFonts('assets/js/app.js');

            expect(array_column(($this->preloaded)(), 'href'))->toBe([$this->uri . '/assets/din-italic-fff666.woff2']);
        });

        it('keeps the resources other code preloads', function () {
            ($this->manifest)()->preloadFonts('assets/css/app.css');

            $resources = apply_filters('wp_preload_resources', [[
                'href' => 'https://example.test/hero.jpg',
                'as' => 'image',
            ]]);

            expect($resources)->toHaveCount(3);
            expect($resources[0]['href'])->toBe('https://example.test/hero.jpg');
        });

        it('registers the filter once for several entries', function () {
            ($this->manifest)()->preloadFonts('assets/css/app.css')->preloadFonts('assets/js/app.js');

            $filters = array_filter(
                ($this->calls)('add_filter'),
                fn(array $call): bool => $call['args']['hook'] === 'wp_preload_resources',
            );

            expect($filters)->toHaveCount(1);
            expect(($this->preloaded)())->toHaveCount(3);
        });

        it('preloads nothing for an entry without fonts or not in the build', function () {
            ($this->manifest)()
                ->preloadFonts('assets/fonts/din-bold.woff2', formats: ['jpg'])
                ->preloadFonts('assets/css/missing.css');

            expect(($this->calls)('add_filter'))->toHaveCount(0);
        });

        it('preloads nothing without a build', function () {
            new ViteManifest($this->dist . '/absent', $this->uri)->preloadFonts('assets/css/app.css');

            expect(($this->calls)('add_filter'))->toHaveCount(0);
        });

        it('preloads nothing while the dev server runs', function () {
            // The dev server serves the fonts from their source path, which only the
            // stylesheet knows: a hashed URL of an older build would load a stale font.
            file_put_contents($this->dist . '/hot', "http://localhost:5173\n");

            ($this->manifest)()->preloadFonts('assets/css/app.css');

            expect(($this->calls)('add_filter'))->toHaveCount(0);
            expect(($this->preloaded)())->toBe([]);
        });
    });

    describe('factories', function () {
        it('reads dist/ inside the active theme', function () {
            // The build has to live inside the theme: only the theme is served, so a
            // dist/ beside it is never reachable from a browser.
            $theme = dirname($this->dist) . '/theme-' . uniqid();
            mkdir($theme, 0o777, true);
            rename($this->dist, $theme . '/dist');

            $GLOBALS['wp_stub_template_directory'] = $theme;
            $GLOBALS['wp_stub_template_directory_uri'] = 'https://example.test/theme';

            ViteManifest::fromTheme()->enqueue('assets/css/app.css', handle: 'theme-styles');

            $styles = ($this->calls)('wp_enqueue_style');

            expect($styles)->toHaveCount(1);
            expect($styles[0]['args']['src'])->toBe('https://example.test/theme/dist/assets/app-abc123.css');

            // Put it back where afterEach expects to find it.
            rename($theme . '/dist', $this->dist);
            @rmdir($theme);
        });

        it('reads the child theme when asked', function () {
            $theme = dirname($this->dist) . '/child-' . uniqid();
            mkdir($theme, 0o777, true);
            rename($this->dist, $theme . '/dist');

            $GLOBALS['wp_stub_stylesheet_directory'] = $theme;
            $GLOBALS['wp_stub_stylesheet_directory_uri'] = 'https://example.test/child';

            ViteManifest::fromChildTheme()->enqueue('assets/css/app.css', handle: 'child-styles');

            $styles = ($this->calls)('wp_enqueue_style');

            expect($styles)->toHaveCount(1);
            expect($styles[0]['args']['src'])->toBe('https://example.test/child/dist/assets/app-abc123.css');

            rename($theme . '/dist', $this->dist);
            @rmdir($theme);
        });
    });

    describe('with the dev server running', function () {
        beforeEach(function () {
            file_put_contents($this->dist . '/hot', "http://localhost:5173\n");
        });

        it('prefers the dev server over a build that also exists', function () {
            $manifest = ($this->manifest)();

            expect($manifest->isDevServer())->toBeTrue();

            $manifest->enqueue('assets/js/app.js', handle: 'theme-app');

            $scripts = ($this->calls)('wp_enqueue_script');
            $sources = array_column(array_column($scripts, 'args'), 'src');

            // The source path, not the hashed build output: the dev server resolves
            // it, and serving the build instead is what makes HMR look broken.
            expect($sources)->toContain('http://localhost:5173/assets/js/app.js');
            expect($sources)->not->toContain($this->uri . '/assets/app-def456.js');
        });

        it('loads the Vite client once, however many entries are enqueued', function () {
            ($this->manifest)()
                ->enqueue('assets/js/app.js', handle: 'theme-app')
                ->enqueue('assets/css/app.css', handle: 'theme-styles');

            $handles = array_column(array_column(($this->calls)('wp_enqueue_script'), 'args'), 'handle');

            expect(array_count_values($handles)['vite-client'])->toBe(1);
        });

        it('enqueues a stylesheet as a module rather than as a link', function () {
            ($this->manifest)()->enqueue('assets/css/app.css', handle: 'theme-styles');

            // The dev server hands CSS over as a module that injects itself; a <link>
            // to the source path would 404.
            expect(($this->calls)('wp_enqueue_style'))->toHaveCount(0);
            expect(($this->calls)('wp_enqueue_script'))->toHaveCount(2);
        });

        it('reports the dev server and still lists the entries of the build', function () {
            $manifest = ($this->manifest)();

            expect($manifest->devServer())->toBe('http://localhost:5173');
            expect(array_column($manifest->entries(), 'entry'))->toBe(['assets/css/app.css', 'assets/js/app.js']);
        });

        it('ignores an empty hot file', function () {
            file_put_contents($this->dist . '/hot', "  \n");

            expect(($this->manifest)()->isDevServer())->toBeFalse();
        });
    });
});
