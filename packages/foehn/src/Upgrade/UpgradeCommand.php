<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Upgrade;

use RuntimeException;
use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Discovery\DiscoveryLocations;

#[AsCliCommand(name: 'upgrade', description: 'Print the changelog entries of a Føhn update', longDescription: <<<'DOC'
    ## DESCRIPTION

    Prints what changed in Føhn between the version a project had and the version
    it has now: the entries of each version after the old one, up to the installed
    one, oldest version first, grouped by version and section. A breaking entry
    starts with **Breaking:** and says what a project must change.

    The entries come from the CHANGELOG.md of each installed Føhn package
    (vendor/studiometa/foehn*/CHANGELOG.md). An entry that two packages give is
    printed once. The command only reads files, and it does not need the
    database.

    Without --from, the old version comes from the composer.lock of the last Git
    commit, so run the command after composer update and before you commit the
    lock. When Git cannot give it, or the lock has the same Føhn versions, the
    command stops and asks for --from.

    ## OPTIONS

    [--from=<version>]
    : The version the project updated from, such as 0.12.0.

    [--breaking]
    : Print only the breaking entries.

    [--format=<format>]
    : Output format. text (default) or json: a list of
      {version, section, breaking, text}.

    ## EXAMPLES

        # After composer update, before the lock is committed
        wp foehn upgrade

        # The breaking entries since 0.12.0, for an agent
        wp foehn upgrade --from=0.12.0 --breaking --format=json
    DOC)]
final readonly class UpgradeCommand implements CliCommandInterface
{
    /** @var list<string> */
    private const array FORMATS = ['text', 'json'];

    private const string ASK_FROM = 'Give the version you updated from with --from=<version>.';

    public function __construct(
        private WpCli $cli,
        private DiscoveryLocations $locations,
    ) {}

    /**
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $format = $assocArgs['format'] ?? 'text';

        if (!is_string($format) || !in_array($format, self::FORMATS, true)) {
            $this->cli->error('Unknown format. Use text or json.');

            return;
        }

        $root = $this->locations->resolveRootPath();

        if ($root === null) {
            $this->cli->error('Could not find the project root: no composer.json with vendor/composer/installed.json.');

            return;
        }

        $packages = InstalledChangelogs::in($root);

        if ($packages === []) {
            $this->cli->error(
                'No installed Føhn package has a CHANGELOG.md. Read https://github.com/studiometa/foehn-framework/blob/main/CHANGELOG.md.',
            );

            return;
        }

        $ranges = $this->ranges($root, $packages, $assocArgs['from'] ?? null);

        if ($ranges === null) {
            return;
        }

        $entries = self::entries($root, $ranges);

        if (array_key_exists('breaking', $assocArgs)) {
            $entries = array_values(array_filter($entries, static fn(ChangelogEntry $entry): bool => $entry->breaking));
        }

        if ($format === 'json') {
            $this->cli->line((string) json_encode(
                array_map(static fn(ChangelogEntry $entry): array => $entry->toArray(), $entries),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
            ));

            return;
        }

        $this->text($ranges, $entries, array_key_exists('breaking', $assocArgs));
    }

    /**
     * The versions to read for each package: after `from`, up to `to`.
     *
     * @param list<array{name: string, version: ?string, path: string}> $packages
     * @return list<array{name: string, from: string, to: ?string, path: string}>|null Null after an error message.
     */
    private function ranges(string $root, array $packages, mixed $from): ?array
    {
        if ($from !== null) {
            $version = is_string($from) ? Changelog::version($from) : null;

            if ($version === null) {
                $this->cli->error('--from must be a version, such as 0.12.0.');

                return null;
            }

            return array_map(static fn(array $package): array => [
                'name' => $package['name'],
                'from' => $version,
                'to' => $package['version'],
                'path' => $package['path'],
            ], $packages);
        }

        try {
            $locked = CommittedLock::versions($root);
        } catch (RuntimeException $exception) {
            $this->cli->error($exception->getMessage() . ' ' . self::ASK_FROM);

            return null;
        }

        $ranges = [];

        foreach ($packages as $package) {
            $old = Changelog::version($locked[$package['name']] ?? '');

            if ($old === null || $old === $package['version']) {
                continue;
            }

            $ranges[] = [
                'name' => $package['name'],
                'from' => $old,
                'to' => $package['version'],
                'path' => $package['path'],
            ];
        }

        if ($ranges === []) {
            $this->cli->error('The composer.lock of the last commit has the same Føhn versions as the installed packages. '
            . self::ASK_FROM);

            return null;
        }

        return $ranges;
    }

    /**
     * The entries of every range, each one once, oldest version first.
     *
     * @param list<array{name: string, from: string, to: ?string, path: string}> $ranges
     * @return list<ChangelogEntry>
     */
    private static function entries(string $root, array $ranges): array
    {
        $versions = [];

        foreach ($ranges as $range) {
            $changelog = Changelog::parse((string) file_get_contents($root . '/' . $range['path']));

            foreach ($changelog->between($range['from'], $range['to']) as $entry) {
                $versions[$entry->version][$entry->section . "\n" . $entry->text] = $entry;
            }
        }

        uksort($versions, static fn(string|int $a, string|int $b): int => version_compare((string) $a, (string) $b));

        return array_merge(...array_map(array_values(...), array_values($versions)));
    }

    /**
     * @param list<array{name: string, from: string, to: ?string, path: string}> $ranges
     * @param list<ChangelogEntry> $entries
     */
    private function text(array $ranges, array $entries, bool $breaking): void
    {
        $from = $ranges[0]['from'];
        $to = $ranges[0]['to'] ?? 'the installed version';

        if ($entries === []) {
            $this->cli->log(sprintf(
                'No %s after %s, up to %s, in %s.',
                $breaking ? 'breaking entries' : 'entries',
                $from,
                $to,
                $ranges[0]['path'],
            ));

            return;
        }

        $this->cli->log(sprintf(
            'Føhn %s → %s: %s from %s.',
            $from,
            $to,
            $breaking ? 'the breaking entries' : 'the entries',
            $ranges[0]['path'],
        ));

        $version = null;
        $section = null;

        foreach ($entries as $entry) {
            if ($entry->version !== $version) {
                $version = $entry->version;
                $section = null;
                $this->cli->line('');
                $this->cli->line('## ' . $version);
            }

            if ($entry->section !== $section) {
                $section = $entry->section;
                $this->cli->line('');

                if ($section !== '') {
                    $this->cli->line('### ' . $section);
                    $this->cli->line('');
                }
            }

            $lines = explode("\n", $entry->text);
            $this->cli->line('- ' . array_shift($lines));

            foreach ($lines as $line) {
                $this->cli->line($line === '' ? '' : '  ' . $line);
            }
        }
    }
}
