<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Hooks\Cleanup\CleanHeadTags;
use Studiometa\Foehn\Hooks\Security\GenericLoginErrors;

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

    it('takes configured hook instances next to class names', function () {
        $login = new GenericLoginErrors(message: 'No.');
        $config = new FoehnConfig(hooks: [CleanHeadTags::class, $login]);

        expect($config->hooks)->toBe([CleanHeadTags::class, $login]);
        expect($config->hookClasses())->toBe([CleanHeadTags::class, GenericLoginErrors::class]);
        expect($config->hookInstances())->toBe([$login]);
    });

    it('refuses a hook entry that is not a class name or an instance', function (mixed $hook, string $type) {
        expect(fn() => new FoehnConfig(hooks: [CleanHeadTags::class, $hook]))
            ->toThrow(InvalidArgumentException::class, sprintf('FoehnConfig hooks[1] is %s.', $type));
    })->with([
        'array' => [['tags' => []], 'array'],
        'int' => [42, 'int'],
        'closure' => [static fn() => null, 'a closure'],
    ]);

    it('refuses hooks that are not a list', function () {
        expect(fn() => new FoehnConfig(hooks: ['clean' => CleanHeadTags::class]))
            ->toThrow(InvalidArgumentException::class, 'must be a list');
    });

    it('refuses an instance whose class is also in another entry', function () {
        expect(fn() => new FoehnConfig(hooks: [CleanHeadTags::class, new CleanHeadTags(tags: [])]))
            ->toThrow(InvalidArgumentException::class, sprintf('gives %s 2 times', CleanHeadTags::class));
        expect(fn() => new FoehnConfig(hooks: [new CleanHeadTags(), new CleanHeadTags(tags: [])]))
            ->toThrow(InvalidArgumentException::class, sprintf('gives %s 2 times', CleanHeadTags::class));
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
