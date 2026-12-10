<?php

declare(strict_types=1);

use Studiometa\Foehn\Views\TwigCache;

beforeEach(function () {
    $this->root = sys_get_temp_dir() . '/foehn-tests/twig-cache-' . uniqid('', true);
    $this->cache = new TwigCache($this->root . '/twig');
});

afterEach(function () {
    if (is_dir($this->root)) {
        chmod($this->root, 0o777);
    }

    removeTestDirectory($this->root);
});

describe('TwigCache', function () {
    it('is in wp-content/cache/foehn/twig by default', function () {
        expect(new TwigCache()->directory())->toBe(WP_CONTENT_DIR . '/cache/foehn/twig');
    });

    it('gives its directory to Twig as the cache option, and keeps the other options', function () {
        $options = $this->cache->environmentOptions(['debug' => false, 'autoescape' => false, 'cache' => false]);

        expect($options)->toBe(['debug' => false, 'autoescape' => false, 'cache' => $this->root . '/twig']);
    });

    it('deletes the compiled templates and says how many it deleted', function () {
        mkdir($this->root . '/twig/ab', 0o777, true);
        mkdir($this->root . '/twig/cd', 0o777, true);
        file_put_contents($this->root . '/twig/ab/one.php', '<?php');
        file_put_contents($this->root . '/twig/cd/two.php', '<?php');
        // A temporary file of a write that stopped: deleted, not counted.
        file_put_contents($this->root . '/twig/cd/.tmp', '');

        expect($this->cache->clear())->toBe(2);
        expect($this->root . '/twig')->not->toBeDirectory();
    });

    it('clears a cache that does not exist', function () {
        expect($this->cache->clear())->toBe(0);
    });

    it('is writable when the nearest parent that exists is writable', function () {
        mkdir($this->root, 0o777, true);

        expect($this->cache->isWritable())->toBeTrue();
    });

    it('is not writable when that parent is not writable', function () {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can write in all directories.');
        }

        mkdir($this->root, 0o555, true);

        expect($this->cache->isWritable())->toBeFalse();
    });
});
