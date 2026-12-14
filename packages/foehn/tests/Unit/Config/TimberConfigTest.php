<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\TimberConfig;

describe('TimberConfig', function () {
    afterEach(function () {
        wp_stub_reset();
    });

    it('can be instantiated with defaults', function () {
        $config = new TimberConfig();

        expect($config->templatesDir)->toBe(['templates']);
        expect($config->twigCache)->toBe('production');
        expect($config->shareTwigEnvironment)->toBeFalse();
    });

    it('can be instantiated with custom values', function () {
        $config = new TimberConfig(
            templatesDir: ['views', 'twig-templates'],
            twigCache: false,
            shareTwigEnvironment: true,
        );

        expect($config->templatesDir)->toBe(['views', 'twig-templates']);
        expect($config->twigCache)->toBeFalse();
        expect($config->shareTwigEnvironment)->toBeTrue();
    });

    it('is readonly', function () {
        expect(TimberConfig::class)->toBeReadonlyClass();
    });

    it('caches the compiled Twig templates in production only by default', function (
        string $environment,
        bool $caches,
    ) {
        $GLOBALS['wp_stub_environment_type'] = $environment;

        expect(new TimberConfig()->cachesTwig())->toBe($caches);
    })->with([
        'local' => ['local', false],
        'development' => ['development', false],
        'staging' => ['staging', false],
        'production' => ['production', true],
    ]);

    it('follows twigCache when a project sets it to true or false', function () {
        $GLOBALS['wp_stub_environment_type'] = 'local';

        expect(new TimberConfig(twigCache: true)->cachesTwig())->toBeTrue();

        $GLOBALS['wp_stub_environment_type'] = 'production';

        expect(new TimberConfig(twigCache: false)->cachesTwig())->toBeFalse();
    });

    it('refuses a string other than production', function () {
        new TimberConfig(twigCache: 'staging');
    })->throws(InvalidArgumentException::class, "true, false or 'production'");
});
