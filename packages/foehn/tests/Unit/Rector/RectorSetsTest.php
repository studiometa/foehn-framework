<?php

declare(strict_types=1);

/**
 * Each Rector set in `rector/` applies to the code of a project from before its release,
 * and gives the code after it. The fixtures of a set are in
 * `tests/Fixtures/Rector/<version>/before/` and `after/`, with the same file names.
 */

$sets = glob(dirname(__DIR__, 3) . '/rector/*.php') ?: [];

afterEach(fn() => removeTestDirectory(sys_get_temp_dir() . '/foehn-tests'));

it('has at least one set', function () use ($sets) {
    expect($sets)->not->toBeEmpty();
});

it('gives the code after the release', function (string $set) {
    $version = basename($set, '.php');
    $fixtures = dirname(__DIR__, 2) . '/Fixtures/Rector/' . $version;
    $before = glob($fixtures . '/before/*.php.inc') ?: [];

    expect($before)->not->toBeEmpty("The set {$version} has no fixture in {$fixtures}/before.");

    $project = testProjectRoot([]);

    foreach ($before as $file) {
        copy($file, $project . '/app/' . basename($file, '.inc'));
    }

    $command = [
        PHP_BINARY,
        dirname(__DIR__, 5) . '/vendor/bin/rector',
        'process',
        $project . '/app',
        '--config=' . $set,
        '--no-progress-bar',
        '--no-diffs',
        '--clear-cache',
    ];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    expect(proc_close($process))->toBe(0, $output);

    foreach ($before as $file) {
        $name = basename($file);

        expect(file_get_contents($project . '/app/' . basename($file, '.inc')))
            ->toBe(file_get_contents($fixtures . '/after/' . $name), "{$version}/{$name}");
    }
})->with(array_combine(
    array_map(fn(string $set) => basename($set), $sets),
    array_map(fn(string $set) => [$set], $sets),
));
