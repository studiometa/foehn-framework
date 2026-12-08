<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Hooks\Cleanup\CleanHeadTags;

describe('FoehnConfig', function () {
    it('can be instantiated with defaults', function () {
        $config = new FoehnConfig();

        expect($config->debug)->toBeFalse();
        expect($config->isDebugEnabled())->toBeFalse();
        expect($config->hooks)->toBe([]);
        expect($config->cliNamespace)->toBe('app');
    });

    it('can be instantiated with debug enabled', function () {
        $config = new FoehnConfig(debug: true);

        expect($config->debug)->toBeTrue();
        expect($config->isDebugEnabled())->toBeTrue();
    });

    it('keeps the hooks of the project', function () {
        expect(new FoehnConfig(hooks: [CleanHeadTags::class])->hooks)->toBe([CleanHeadTags::class]);
    });

    it('keeps the cli namespace of the project', function () {
        expect(new FoehnConfig(cliNamespace: 'site')->cliNamespace)->toBe('site');
    });

    it('refuses a cli namespace that WP-CLI cannot reach or that is the framework one', function (string $namespace) {
        expect(fn() => new FoehnConfig(cliNamespace: $namespace))
            ->toThrow(InvalidArgumentException::class, sprintf('"%s" is not a valid cliNamespace', $namespace));
    })->with(['empty' => [''], 'space' => ['my site'], 'uppercase' => ['App'], 'framework' => ['foehn']]);

    it('holds the global values only', function () {
        $parameters = array_map(
            static fn(ReflectionParameter $parameter): string => $parameter->getName(),
            new ReflectionMethod(FoehnConfig::class, '__construct')->getParameters(),
        );

        expect($parameters)->toBe(['debug', 'hooks', 'cliNamespace']);
        expect(method_exists(FoehnConfig::class, 'fromArray'))->toBeFalse();
    });
});
