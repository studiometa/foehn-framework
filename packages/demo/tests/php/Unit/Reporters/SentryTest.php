<?php

declare(strict_types=1);

use Demo\Reporters\Sentry;
use Sentry\SentrySdk;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Contracts\ExceptionReporter;

describe('Sentry', function () {
    it('is a reporter that discovery finds', function () {
        $class = new ReflectionClass(Sentry::class);

        expect($class->implementsInterface(ExceptionReporter::class))->toBeTrue();
        expect($class->isAbstract())->toBeFalse();
    });

    it('does nothing while nothing starts the SDK, as on the demo', function () {
        SentrySdk::init();

        expect(fn() => new Sentry(new FoehnConfig(debug: true))->report(new RuntimeException('The copy is empty.'), [
            'source' => 'report',
        ]))->not->toThrow(Throwable::class);
        expect(SentrySdk::getCurrentHub()->getClient())->toBeNull();
    });
});
