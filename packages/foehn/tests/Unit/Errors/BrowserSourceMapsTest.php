<?php

declare(strict_types=1);

use Studiometa\Foehn\Errors\BrowserSourceMaps;

describe('BrowserSourceMaps', function () {
    it('maps the frames of a sample of the current build to the source files and lines', function () {
        $maps = new BrowserSourceMaps(SOURCE_MAP_THEME, sourceMapBuild());

        $entry = $maps->map(browserStoreEntry([
            'file' => SOURCE_MAP_FILE,
            'line' => 1,
            'build' => sourceMapBuild(),
            'stack' => [
                builtFrame('textContent', 'e'),
                builtFrame('e(document', 't'),
                'dist/assets/vendor-AbCd1234.js:1:10 x()',
                '+2 other frames',
            ],
        ]));

        expect($entry['file'])->toBe('assets/js/app.js');
        expect($entry['line'])->toBe(2);
        expect($entry['frames'])->toBe(BrowserSourceMaps::MAPPED);
        expect($entry['stack'])->toBe([
            'assets/js/app.js:2:41 mountCard()',
            'assets/js/app.js:6:5 start()',
            'dist/assets/vendor-AbCd1234.js:1:10 x()',
            '+2 other frames',
        ]);
    });

    it('keeps the frames of a sample of an earlier build, and says so', function () {
        $maps = new BrowserSourceMaps(SOURCE_MAP_THEME, sourceMapBuild());
        $sample = browserStoreEntry([
            'file' => SOURCE_MAP_FILE,
            'build' => 'old00001',
            'stack' => [builtFrame('textContent', 'e')],
        ]);

        expect($maps->map($sample))->toBe([...$sample, 'frames' => BrowserSourceMaps::EARLIER_BUILD]);
    });

    it('keeps the frames when the build has no source map for them', function () {
        $maps = new BrowserSourceMaps(SOURCE_MAP_THEME, sourceMapBuild());
        $sample = browserStoreEntry(['build' => sourceMapBuild()]);

        expect($maps->map($sample))->toBe([...$sample, 'frames' => BrowserSourceMaps::NO_MAP]);
    });

    it('does not read a file outside dist', function (string $frame) {
        $maps = new BrowserSourceMaps(SOURCE_MAP_THEME, sourceMapBuild());
        $sample = browserStoreEntry(['build' => sourceMapBuild(), 'stack' => [$frame]]);

        expect($maps->map($sample)['frames'])->toBe(BrowserSourceMaps::NO_MAP);
    })->with([
        'parent directory' => ['dist/../dist/assets/assets/js/app-BNNWR8jF.js:1:10 e()'],
        'other directory' => ['assets/js/app.js:1:10 e()'],
        'not a script' => ['dist/.vite/manifest.json:1:1'],
    ]);

    it('returns an entry without a build or a stack as it is', function (array $entry) {
        $maps = new BrowserSourceMaps(SOURCE_MAP_THEME, sourceMapBuild());

        expect($maps->map($entry))->toBe($entry);
    })->with([
        'Vite dev server' => [['level' => 'error', 'file' => 'theme/assets/js/app.js', 'stack' => ['a.js:1 b()']]],
        'failed resource' => [browserStoreEntry(['level' => 'resource', 'stack' => []])],
        'no build' => [browserStoreEntry(['build' => null])],
    ]);
});
