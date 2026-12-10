<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `wp foehn errors`, against a real WordPress in the `local` environment.
 *
 * The unit suite proves what the recorder writes for each kind of error. What only a
 * real site can show is that the kernel starts the recorder, that an uncaught
 * exception still ends the process with PHP's fatal error, and that the command reads
 * back what the recorder wrote.
 */

/**
 * The entries the command printed as JSON.
 *
 * Site::run() merges stderr, where this image prints PHP deprecations, so the JSON is
 * the last line that decodes to a list.
 *
 * @return list<array<string, mixed>>
 */
function recordedErrors(): array
{
    $lines = explode("\n", Site::run('wp foehn errors --format=json --limit=5')['output']);

    foreach (array_reverse($lines) as $line) {
        $entries = json_decode(trim($line), true);

        if (is_array($entries) && array_is_list($entries)) {
            return $entries;
        }
    }

    return [];
}

beforeEach(function () {
    Site::isRunning() || $this->markTestSkipped('ddev is not running — run `ddev start` and try again.');

    Site::run('wp foehn errors --clear');
});

afterEach(fn() => Site::run('wp foehn errors --clear'));

// An `Error` reaches PHP's exception handler. WP-CLI 3 catches an `Exception` that a
// command throws and prints it as `Error: <class>: <message>` with exit 1: the recorder
// reads it from WP-CLI's logger.

it('records an uncaught exception, and PHP still ends the process with its fatal error', function () {
    $result = Site::run("wp eval 'throw new Error(\"Errors smoke test\");'");

    expect($result['status'])->not->toBe(0, $result['output']);
    expect($result['output'])->toContain('Errors smoke test');

    $entries = recordedErrors();

    expect($entries)->toHaveCount(1);
    expect($entries[0]['level'])->toBe('exception');
    expect($entries[0]['exception.type'])->toBe(Error::class);
    expect($entries[0]['exception.message'])->toBe('Errors smoke test');
    expect($entries[0]['method'])->toBe('CLI');
    expect($entries[0]['url'])->toContain('wp eval');
    expect($entries[0])->toHaveKey('http.request.id');
});

it('records an exception that WP-CLI catches around a command', function () {
    $result = Site::run("wp eval 'throw new RuntimeException(\"Errors smoke caught\");'");

    expect($result['status'])->toBe(1, $result['output']);
    expect($result['output'])->toContain('Error: RuntimeException: Errors smoke caught');

    $entries = recordedErrors();

    expect($entries)->toHaveCount(1);
    expect($entries[0]['level'])->toBe('exception');
    expect($entries[0]['exception.type'])->toBe(RuntimeException::class);
    expect($entries[0]['exception.message'])->toBe('Errors smoke caught');
    expect($entries[0]['method'])->toBe('CLI');
});

it('does not record an exception that a command passes to WP_CLI::error() itself', function () {
    $result = Site::run(
        "wp eval 'try { throw new RuntimeException(\"Errors smoke handled\"); } catch (RuntimeException \$e) { WP_CLI::error(\$e); }'",
    );

    expect($result['status'])->toBe(1, $result['output']);
    expect($result['output'])->toContain('Errors smoke handled');
    expect(recordedErrors())->toBe([]);
});

it('prints the last error in a few lines', function () {
    Site::run("wp eval 'throw new TypeError(\"Errors smoke text\");'");

    $output = Site::run('wp foehn errors')['output'];

    expect($output)->toContain('TypeError: Errors smoke text');
    expect(substr_count(trim($output), "\n"))->toBeLessThan(15);
});

it('clears the log', function () {
    Site::run("wp eval 'throw new Error(\"Errors smoke clear\");'");
    Site::run('wp foehn errors --clear');

    expect(recordedErrors())->toBe([]);
});

it('reads the browser log that the Vite dev server writes in the theme', function () {
    $file = Site::path('theme/dist/browser-errors.jsonl');
    $created = !is_dir(dirname($file)) && mkdir(dirname($file), 0o775, true);

    try {
        file_put_contents($file, json_encode([
            'time' => gmdate('Y-m-d\TH:i:s\Z'),
            'level' => 'error',
            'class' => 'TypeError',
            'message' => 'Browser smoke test',
            'file' => 'theme/assets/js/app.js',
            'line' => 4,
            'stack' => ['theme/assets/js/app.js:4'],
        ])
            . "\n");

        $output = Site::run('wp foehn errors --browser')['output'];

        expect($output)->toContain('TypeError: Browser smoke test');
        expect($output)->toContain('in theme/assets/js/app.js:4');
    } finally {
        unlink($file);
        $created && rmdir(dirname($file));
    }
});
