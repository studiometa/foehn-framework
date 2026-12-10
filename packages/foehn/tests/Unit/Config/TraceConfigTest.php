<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\TraceConfig;

describe('TraceConfig', function () {
    afterEach(function () {
        wp_stub_reset();
        putenv(TraceConfig::TRACE_REQUESTS_VARIABLE);
    });

    it('follows FOEHN_TRACE_REQUESTS when traceRequests is null, after traceRequests', function () {
        $GLOBALS['wp_stub_environment_type'] = 'production';
        putenv('FOEHN_TRACE_REQUESTS=on');

        expect(new TraceConfig()->tracesRequests())->toBeTrue();
        expect(new TraceConfig(traceRequests: false)->tracesRequests())->toBeFalse();

        $GLOBALS['wp_stub_environment_type'] = 'local';
        putenv('FOEHN_TRACE_REQUESTS=off');

        expect(new TraceConfig()->tracesRequests())->toBeFalse();
    });

    it('leaves tracing to the environment by default', function () {
        expect(new TraceConfig()->traceRequests)->toBeNull();
    });

    it('traces requests in the local and development environments by default', function (
        string $environment,
        bool $traces,
    ) {
        $GLOBALS['wp_stub_environment_type'] = $environment;

        expect(new TraceConfig()->tracesRequests())->toBe($traces);
    })->with([
        'local' => ['local', true],
        'development' => ['development', true],
        'staging' => ['staging', false],
        'production' => ['production', false],
    ]);

    it('follows traceRequests when a project sets it', function () {
        $GLOBALS['wp_stub_environment_type'] = 'local';

        expect(new TraceConfig(traceRequests: false)->tracesRequests())->toBeFalse();

        $GLOBALS['wp_stub_environment_type'] = 'production';

        expect(new TraceConfig(traceRequests: true)->tracesRequests())->toBeTrue();
    });
});
