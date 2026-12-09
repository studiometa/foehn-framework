<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\ErrorsConfig;

describe('ErrorsConfig', function () {
    afterEach(function () {
        wp_stub_reset();
        putenv(ErrorsConfig::RECORD_ERRORS_VARIABLE);
    });

    it('leaves both values to the environment by default', function () {
        $config = new ErrorsConfig();

        expect($config->recordErrors)->toBeNull();
        expect($config->recordBrowserErrors)->toBeNull();
    });

    describe('recordsErrors', function () {
        it('records errors in the local and development environments by default', function (
            string $environment,
            bool $records,
        ) {
            $GLOBALS['wp_stub_environment_type'] = $environment;

            expect(new ErrorsConfig()->recordsErrors())->toBe($records);
        })->with([
            'local' => ['local', true],
            'development' => ['development', true],
            'staging' => ['staging', false],
            'production' => ['production', false],
        ]);

        it('follows recordErrors when a project sets it', function () {
            $GLOBALS['wp_stub_environment_type'] = 'local';

            expect(new ErrorsConfig(recordErrors: false)->recordsErrors())->toBeFalse();

            $GLOBALS['wp_stub_environment_type'] = 'production';

            expect(new ErrorsConfig(recordErrors: true)->recordsErrors())->toBeTrue();
        });

        it('follows FOEHN_RECORD_ERRORS when recordErrors is null', function () {
            $GLOBALS['wp_stub_environment_type'] = 'production';
            putenv('FOEHN_RECORD_ERRORS=1');

            expect(new ErrorsConfig()->recordsErrors())->toBeTrue();

            $GLOBALS['wp_stub_environment_type'] = 'local';
            putenv('FOEHN_RECORD_ERRORS=0');

            expect(new ErrorsConfig()->recordsErrors())->toBeFalse();
        });

        it('gives recordErrors precedence over FOEHN_RECORD_ERRORS', function () {
            $GLOBALS['wp_stub_environment_type'] = 'production';
            putenv('FOEHN_RECORD_ERRORS=1');

            expect(new ErrorsConfig(recordErrors: false)->recordsErrors())->toBeFalse();
        });

        it('uses the environment when FOEHN_RECORD_ERRORS is empty', function () {
            $GLOBALS['wp_stub_environment_type'] = 'production';
            putenv('FOEHN_RECORD_ERRORS=');

            expect(new ErrorsConfig()->recordsErrors())->toBeFalse();
        });
    });

    describe('recordsBrowserErrors', function () {
        it('records browser errors in the local, development and staging environments by default', function (
            string $environment,
            bool $records,
        ) {
            $GLOBALS['wp_stub_environment_type'] = $environment;

            expect(new ErrorsConfig()->recordsBrowserErrors())->toBe($records);
        })->with([
            'local' => ['local', true],
            'development' => ['development', true],
            'staging' => ['staging', true],
            'production' => ['production', false],
        ]);

        it('follows recordBrowserErrors when a project sets it', function () {
            $GLOBALS['wp_stub_environment_type'] = 'local';

            expect(new ErrorsConfig(recordBrowserErrors: false)->recordsBrowserErrors())->toBeFalse();

            $GLOBALS['wp_stub_environment_type'] = 'production';

            expect(new ErrorsConfig(recordBrowserErrors: true)->recordsBrowserErrors())->toBeTrue();
        });
    });
});
