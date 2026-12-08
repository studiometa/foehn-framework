<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Discovery\DiscoveryLocations;
use Studiometa\Foehn\Upgrade\UpgradeCommand;

const UPGRADE_CHANGELOG = <<<'MD'
    # Changelog

    ## 0.14.0 - 2026-12-10

    ### Changed

    - **Breaking:** `Kernel::boot()` takes the app path only. Write its values in the config files:

      | Key     | File                   |
      | ------- | ---------------------- |
      | `hooks` | `foehn.config.php`     |

    - The starter moves its config to `theme/app/`. ([#442])

    [#442]: https://github.com/studiometa/foehn-framework/pull/442

    ## 0.13.6 - 2026-12-07

    ### Fixed

    - A page cache write that a flush interrupts no longer emits a PHP warning. ([#430])

    [#430]: https://github.com/studiometa/foehn-framework/pull/430

    ## 0.13.5 - 2026-12-07

    ### Dependencies

    - Update demo devDependencies ([#410])

    [#410]: https://github.com/studiometa/foehn-framework/pull/410
    MD;

/**
 * A project with studiometa/foehn and studiometa/foehn-acf at 0.14.0, both with the
 * same changelog, and studiometa/ui, which is not a Føhn package.
 *
 * @param array<string, string> $files
 */
function upgradeProject(array $files = []): string
{
    return testProjectRoot([
        'vendor/composer/installed.json' => json_encode([
            'packages' => [
                ['name' => 'studiometa/foehn', 'version' => '0.14.0', 'install-path' => '../studiometa/foehn'],
                ['name' => 'studiometa/foehn-acf', 'version' => 'v0.14.0', 'install-path' => '../studiometa/foehn-acf'],
                ['name' => 'studiometa/ui', 'version' => '2.0.0', 'install-path' => '../studiometa/ui'],
            ],
        ]),
        'vendor/studiometa/foehn/CHANGELOG.md' => UPGRADE_CHANGELOG,
        'vendor/studiometa/foehn-acf/CHANGELOG.md' => UPGRADE_CHANGELOG,
        'vendor/studiometa/ui/CHANGELOG.md' => "## 2.0.0 - 2026-12-01\n\n### Changed\n\n- **Breaking:** Not Føhn.\n",
        ...$files,
    ]);
}

function upgradeCommand(string $root): UpgradeCommand
{
    return new UpgradeCommand(new WpCli(), new DiscoveryLocations($root . '/app'));
}

/**
 * A composer.lock with these versions.
 *
 * @param array<string, string> $versions
 */
function upgradeLock(array $versions): string
{
    $packages = [];

    foreach ($versions as $name => $version) {
        $packages[] = ['name' => $name, 'version' => $version];
    }

    return (string) json_encode(['packages' => $packages, 'packages-dev' => []]);
}

/**
 * Commit the files of the project in a new Git repository.
 */
function upgradeCommit(string $root): void
{
    foreach ([
        ['init', '--quiet'],
        ['add', '--all'],
        ['-c', 'user.name=Test', '-c', 'user.email=test@example.com', 'commit', '--quiet', '-m', 'Install'],
    ] as $arguments) {
        exec(implode(' ', array_map(escapeshellarg(...), [
            'git',
            '-C',
            $root,
            ...$arguments,
        ])) . ' 2>&1', $output, $status);

        if ($status !== 0) {
            throw new RuntimeException(implode("\n", $output));
        }
    }
}

/**
 * @return list<string>
 */
function upgradeMessages(string $call): array
{
    return array_column(array_column(wp_stub_get_calls($call), 'args'), 'message');
}

function upgradeJson(): mixed
{
    $lines = upgradeMessages('wp_cli_line');

    return json_decode((string) end($lines), true, flags: JSON_THROW_ON_ERROR);
}

function upgradeError(): ?string
{
    return upgradeMessages('wp_cli_error')[0] ?? null;
}

beforeEach(fn() => wp_stub_reset());

afterEach(fn() => removeTestDirectory(sys_get_temp_dir() . '/foehn-tests'));

describe('wp foehn upgrade', function () {
    it('is registered as foehn upgrade', function () {
        $attribute = new ReflectionClass(UpgradeCommand::class)->getAttributes(AsCliCommand::class)[0]->newInstance();

        expect($attribute->name)->toBe('upgrade');
    });

    it('prints the entries after --from as JSON, oldest version first, each entry once', function () {
        upgradeCommand(upgradeProject())([], ['from' => '0.13.5', 'format' => 'json']);

        expect(upgradeError())->toBeNull();
        expect(upgradeJson())->toBe([
            [
                'version' => '0.13.6',
                'section' => 'Fixed',
                'breaking' => false,
                'text' => 'A page cache write that a flush interrupts no longer emits a PHP warning. (#430)',
            ],
            [
                'version' => '0.14.0',
                'section' => 'Changed',
                'breaking' => true,
                'text' => implode("\n", [
                    '**Breaking:** `Kernel::boot()` takes the app path only. Write its values in the config files:',
                    '',
                    '| Key     | File                   |',
                    '| ------- | ---------------------- |',
                    '| `hooks` | `foehn.config.php`     |',
                ]),
            ],
            [
                'version' => '0.14.0',
                'section' => 'Changed',
                'breaking' => false,
                'text' => 'The starter moves its config to `theme/app/`. (#442)',
            ],
        ]);
    });

    it('prints only the breaking entries with --breaking', function () {
        upgradeCommand(upgradeProject())([], ['from' => 'v0.13.0', 'breaking' => true, 'format' => 'json']);

        $entries = upgradeJson();

        expect($entries)->toHaveCount(1);
        expect($entries[0]['version'])->toBe('0.14.0');
        expect($entries[0]['breaking'])->toBeTrue();
    });

    it('prints the entries as Markdown, grouped by version and section', function () {
        upgradeCommand(upgradeProject())([], ['from' => '0.13.5']);

        expect(upgradeMessages('wp_cli_log'))->toBe([
            'Føhn 0.13.5 → 0.14.0: the entries from vendor/studiometa/foehn/CHANGELOG.md.',
        ]);
        expect(implode("\n", upgradeMessages('wp_cli_line')))
            ->toBe(implode("\n", [
                '',
                '## 0.13.6',
                '',
                '### Fixed',
                '',
                '- A page cache write that a flush interrupts no longer emits a PHP warning. (#430)',
                '',
                '## 0.14.0',
                '',
                '### Changed',
                '',
                '- **Breaking:** `Kernel::boot()` takes the app path only. Write its values in the config files:',
                '',
                '  | Key     | File                   |',
                '  | ------- | ---------------------- |',
                '  | `hooks` | `foehn.config.php`     |',
                '- The starter moves its config to `theme/app/`. (#442)',
            ]));
    });

    it('says when there is nothing after --from', function () {
        upgradeCommand(upgradeProject())([], ['from' => '0.14.0']);

        expect(upgradeMessages('wp_cli_log'))->toBe([
            'No entries after 0.14.0, up to 0.14.0, in vendor/studiometa/foehn/CHANGELOG.md.',
        ]);
    });

    it('prints an empty list as JSON when there is nothing after --from', function () {
        upgradeCommand(upgradeProject())([], ['from' => '0.14.0', 'format' => 'json']);

        expect(upgradeJson())->toBe([]);
    });

    it('refuses a --from that is not a version', function () {
        upgradeCommand(upgradeProject())([], ['from' => 'latest']);

        expect(upgradeError())->toBe('--from must be a version, such as 0.12.0.');
    });

    it('refuses an unknown format', function () {
        upgradeCommand(upgradeProject())([], ['from' => '0.13.5', 'format' => 'yaml']);

        expect(upgradeError())->toBe('Unknown format. Use text or json.');
    });

    it('stops when no installed Føhn package has a changelog', function () {
        $root = testProjectRoot([
            'vendor/composer/installed.json' => json_encode([
                'packages' => [
                    ['name' => 'studiometa/foehn', 'version' => '0.13.0', 'install-path' => '../studiometa/foehn'],
                ],
            ]),
        ]);

        upgradeCommand($root)([], ['from' => '0.12.0']);

        expect(upgradeError())->toContain('No installed Føhn package has a CHANGELOG.md');
    });

    it('reads the old version from the composer.lock of the last commit', function () {
        $root = upgradeProject(['composer.lock' => upgradeLock([
            'studiometa/foehn' => '0.13.5',
            'studiometa/foehn-acf' => '0.13.5',
        ])]);
        upgradeCommit($root);
        file_put_contents($root . '/composer.lock', upgradeLock([
            'studiometa/foehn' => '0.14.0',
            'studiometa/foehn-acf' => '0.14.0',
        ]));

        upgradeCommand($root)([], ['format' => 'json']);

        expect(upgradeError())->toBeNull();
        expect(array_column(upgradeJson(), 'version'))->toBe(['0.13.6', '0.14.0', '0.14.0']);
    });

    it('asks for --from when the lock of the last commit has the installed versions', function () {
        $root = upgradeProject(['composer.lock' => upgradeLock([
            'studiometa/foehn' => '0.14.0',
            'studiometa/foehn-acf' => '0.14.0',
        ])]);
        upgradeCommit($root);

        upgradeCommand($root)([], []);

        expect(upgradeError())->toContain('the same Føhn versions')->toContain('--from=<version>');
    });

    it('asks for --from when Git cannot give the lock', function () {
        upgradeCommand(upgradeProject())([], []);

        expect(upgradeError())
            ->toStartWith('Git could not give the composer.lock of the last commit')
            ->toEndWith('Give the version you updated from with --from=<version>.');
    });
});
