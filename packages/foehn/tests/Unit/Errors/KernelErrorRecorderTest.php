<?php

declare(strict_types=1);

use Studiometa\Foehn\Errors\ErrorRecorder;
use Studiometa\Foehn\Errors\ErrorsCommand;
use Studiometa\Foehn\Errors\WpCliLogger;
use Studiometa\Foehn\Kernel;
use Studiometa\Foehn\Trace\RequestTrace;

/**
 * When the kernel starts the error recorder, and when it leaves it alone.
 */
describe('Kernel: the error recorder', function () {
    afterEach(function () {
        // Put PHP's handlers back: the suite runs with failOnWarning.
        Kernel::get(ErrorRecorder::class)->stop();
        Kernel::reset();
        wp_stub_reset();
        // wp_stub_reset() keeps the environment: a later test would boot in `local`.
        unset($GLOBALS['wp_stub_environment_type']);
    });

    it('does not start it in production', function () {
        Kernel::boot(dirname(__DIR__, 3) . '/src');

        expect(Kernel::get(ErrorRecorder::class)->isStarted())->toBeFalse();
    });

    it('starts it in the local environment', function () {
        $GLOBALS['wp_stub_environment_type'] = 'local';

        Kernel::boot(dirname(__DIR__, 3) . '/src');

        expect(Kernel::get(ErrorRecorder::class)->isStarted())->toBeTrue();
    });

    it('starts it in production when the config asks for it', function () {
        Kernel::boot(testConfigApp('errors', 'new Studiometa\\Foehn\\Config\\ErrorsConfig(recordErrors: true)'));

        expect(Kernel::get(ErrorRecorder::class)->isStarted())->toBeTrue();
    });

    it('builds the command WP-CLI resolves, and shares one request context', function () {
        Kernel::boot(dirname(__DIR__, 3) . '/src');

        expect(Kernel::get(ErrorsCommand::class))->toBeInstanceOf(ErrorsCommand::class);
        expect(Kernel::get(RequestTrace::class))->toBe(Kernel::get(RequestTrace::class));
    });
});

/**
 * The class of the WP-CLI logger after the kernel boots under WP-CLI, in a process of
 * its own: WP_CLI, once defined, stays defined for the suite.
 */
function wpCliLoggerAfterBoot(string $environment, string $appPath): string
{
    $result = runInOwnProcess(sprintf(<<<'PHP'
        define('WP_CLI', true);
        $GLOBALS['wp_stub_environment_type'] = %s;
        WP_CLI::set_logger(new stdClass());
        Studiometa\Foehn\Kernel::boot(%s);
        echo get_class(WP_CLI::get_logger()), "\n";
        PHP, var_export($environment, true), var_export($appPath, true)));

    expect($result['status'])->toBe(0, $result['output']);

    return trim($result['output']);
}

describe('Kernel: the WP-CLI logger and the reporters', function () {
    it('puts its logger in front of the WP-CLI logger in production when a reporter exists', function () {
        expect(wpCliLoggerAfterBoot('production', testFixturePath('Reporters')))->toBe(WpCliLogger::class);
    });

    it('leaves the WP-CLI logger alone in production with no reporter', function () {
        expect(wpCliLoggerAfterBoot('production', testAppPath()))->toBe(stdClass::class);
    });
});

describe('Kernel: the error recorder under WP-CLI', function () {
    it('puts its logger in front of the WP-CLI logger under WP-CLI', function () {
        // In a process of its own: WP_CLI, once defined, stays defined for the suite.
        $script = <<<'PHP'
            require %s;
            define('WP_CLI', true);
            $GLOBALS['wp_stub_environment_type'] = 'local';
            WP_CLI::set_logger(new stdClass());
            Studiometa\Foehn\Kernel::boot(%s);
            echo get_class(WP_CLI::get_logger()), "\n";
            PHP;

        $output = [];
        $status = 0;
        exec(
            'php -r '
            . escapeshellarg(sprintf(
                $script,
                var_export(dirname(__DIR__, 2) . '/bootstrap.php', true),
                var_export(dirname(__DIR__, 3) . '/src', true),
            ))
            . ' 2>&1',
            $output,
            $status,
        );

        $printed = implode("\n", $output);

        expect($status)->toBe(0, $printed);
        expect($output)->toContain(WpCliLogger::class);
    });
});
