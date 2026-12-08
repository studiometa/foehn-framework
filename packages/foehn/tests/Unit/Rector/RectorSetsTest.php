<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\DiscoveryLocations;

/**
 * `rector/upgrade.php` includes the set of each version, `rector/<version>.php`. A set
 * applies to the code of a project from before its release, and gives the code after it.
 * The fixtures of a set are in `tests/Fixtures/Rector/<version>/before/` and `after/`,
 * with the same file names.
 */

$rector = dirname(__DIR__, 3) . '/rector';
$sets = array_values(array_filter(
    glob($rector . '/*.php') ?: [],
    fn(string $set) => preg_match('/^\d+\.\d+\.\d+\.php$/', basename($set)) === 1,
));
$fixtures = dirname(__DIR__, 2) . '/Fixtures/Rector';

/**
 * Run Rector with a config on a copy of the fixtures in a new project, and return the
 * code of each copy, by fixture path. A copy keeps the version folder of its fixture,
 * so two versions can have a fixture with the same name.
 *
 * @param list<string> $files
 * @return array<string, string>
 */
$apply = function (string $config, array $files) use ($fixtures): array {
    $project = testProjectRoot([]);
    $copies = [];

    foreach ($files as $file) {
        $copy = $project . '/app/' . dirname(substr($file, strlen($fixtures) + 1), 2) . '/' . basename($file, '.inc');
        $copies[$file] = $copy;

        if (!is_dir(dirname($copy))) {
            mkdir(dirname($copy), 0o777, true);
        }

        copy($file, $copy);
    }

    $command = [
        PHP_BINARY,
        dirname(__DIR__, 5) . '/vendor/bin/rector',
        'process',
        $project . '/app',
        '--config=' . $config,
        '--no-progress-bar',
        '--no-diffs',
        '--clear-cache',
    ];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    expect(proc_close($process))->toBe(0, $output);

    return array_map(fn(string $copy) => (string) file_get_contents($copy), $copies);
};

afterEach(fn() => removeTestDirectory(sys_get_temp_dir() . '/foehn-tests'));

it('has at least one set', function () use ($sets) {
    expect($sets)->not->toBeEmpty();
});

it('includes each set in upgrade.php', function () use ($rector, $sets) {
    $upgrade = (string) file_get_contents($rector . '/upgrade.php');

    foreach ($sets as $set) {
        expect($upgrade)->toContain("__DIR__ . '/" . basename($set) . "'");
    }
});

it('gives the code after the release', function (string $set) use ($fixtures, $apply) {
    $version = basename($set, '.php');
    $before = glob($fixtures . '/' . $version . '/before/*.php.inc') ?: [];

    expect($before)->not->toBeEmpty("The set {$version} has no fixture in {$fixtures}/{$version}/before.");

    foreach ($apply($set, $before) as $file => $code) {
        $name = basename($file);

        expect($code)->toBe(file_get_contents($fixtures . '/' . $version . '/after/' . $name), "{$version}/{$name}");
    }
})->with(array_combine(
    array_map(fn(string $set) => basename($set), $sets),
    array_map(fn(string $set) => [$set], $sets),
));

it('changes nothing in code that the sets already upgraded', function () use ($rector, $fixtures, $apply) {
    $after = glob($fixtures . '/*/after/*.php.inc') ?: [];

    expect($after)->not->toBeEmpty();

    foreach ($apply($rector . '/upgrade.php', $after) as $file => $code) {
        expect($code)->toBe(file_get_contents($file), substr($file, strlen($fixtures) + 1));
    }
});

it('keeps the rules out of the Composer autoload', function () {
    /** @var array{autoload: array{psr-4: array<string, string>, files: list<string>}} $composer */
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/composer.json'), true);

    $paths = [...array_values($composer['autoload']['psr-4']), ...$composer['autoload']['files']];

    foreach ($paths as $path) {
        expect($path)->not->toStartWith('rector');
    }
});

it('keeps the rules out of the discovery locations', function () use ($rector) {
    $locations = new DiscoveryLocations(dirname(__DIR__, 2) . '/Fixtures/App')->all();
    $installed = dirname(__DIR__, 5) . '/vendor/studiometa/foehn/rector';
    $directories = array_filter([realpath($rector), realpath($installed)]);

    expect($locations)->not->toBeEmpty();
    expect($directories)->not->toBeEmpty();

    foreach ($locations as $location) {
        $path = rtrim((string) realpath($location->path), '/') . '/';

        foreach ($directories as $directory) {
            expect($directory . '/')->not->toStartWith($path, "{$location->namespace} reaches {$directory}");
        }
    }
});
