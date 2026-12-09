<?php

declare(strict_types=1);

use Studiometa\Foehn\Errors\ServiceAttributes;

describe('ServiceAttributes', function () {
    beforeEach(function () {
        putenv('OTEL_SERVICE_NAME');
        putenv('OTEL_RESOURCE_ATTRIBUTES');
    });

    afterEach(function () {
        putenv('OTEL_SERVICE_NAME');
        putenv('OTEL_RESOURCE_ATTRIBUTES');
    });

    it('reads the key=value pairs of OTEL_RESOURCE_ATTRIBUTES', function () {
        expect(ServiceAttributes::resourceAttributes(
            ' service.name = acme%2Fsite ,service.version=1.4.0,empty=, =orphan,no-value',
        ))->toBe([
            'service.name' => 'acme/site',
            'service.version' => '1.4.0',
        ]);
        expect(ServiceAttributes::resourceAttributes(''))->toBe([]);
    });

    it('takes the name and the version of the root package, with the commit of a branch', function () {
        $attributes = ServiceAttributes::fromComposer(
            static fn(): array => [
                'name' => 'acme/site',
                'pretty_version' => 'dev-main',
                'reference' => '3fa2c1b4d5e6f7',
            ],
            static fn(): ?string => '0.14.0',
        );

        expect($attributes->name)->toBe('acme/site');
        expect($attributes->version)->toBe('dev-main@3fa2c1b');
        expect($attributes->foehnVersion)->toBe('0.14.0');
    });

    it('has no name for a root package without one, and no version for an empty one', function () {
        $attributes = ServiceAttributes::fromComposer(
            static fn(): array => ['name' => '__root__', 'pretty_version' => '', 'reference' => null],
            static fn(): ?string => null,
        );

        expect($attributes->name)->toBeNull();
        expect($attributes->version)->toBeNull();
        expect($attributes->foehnVersion)->toBeNull();
    });

    it('prefers the OpenTelemetry variables to the root package', function () {
        putenv('OTEL_SERVICE_NAME=acme-web');
        putenv('OTEL_RESOURCE_ATTRIBUTES=service.name=ignored,service.version=2.0.0');

        $attributes = ServiceAttributes::fromComposer(
            static fn(): array => ['name' => 'acme/site', 'pretty_version' => '1.4.0', 'reference' => null],
            static fn(): ?string => '0.14.0',
        );

        expect($attributes->name)->toBe('acme-web');
        expect($attributes->version)->toBe('2.0.0');
    });

    it('gives null values when Composer cannot tell', function () {
        $attributes = ServiceAttributes::fromComposer(
            static fn(): array => throw new RuntimeException('No installed.php.'),
            static fn(): ?string => throw new OutOfBoundsException('Package "studiometa/foehn" is not installed'),
        );

        expect($attributes->toArray())->toBe([
            'service.name' => null,
            'service.version' => null,
            'deployment.environment.name' => $attributes->environment,
            'foehn.version' => null,
        ]);
    });

    it('detects the attributes of the installed project', function () {
        $attributes = ServiceAttributes::detect();

        expect($attributes->foehnVersion)->toBeString();
        expect($attributes->environment)->not->toBe('');
    });
});
