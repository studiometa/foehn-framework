<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

use Composer\Semver\Comparator;

/**
 * What one package declares in `extra.foehn-scaffold` of its `composer.json`.
 *
 * ```json
 * "extra": {
 *     "foehn-scaffold": {
 *         "files": {
 *             "nginx/foehn.conf": "scaffold/nginx/foehn.conf",
 *             "mago.toml": { "source": "scaffold/mago.toml", "mode": "merge" }
 *         },
 *         "migrations": {
 *             "1.2.0": "migrations/1.2.0.php",
 *             "2.0.0": { "rector": "migrations/rector-2.0.0.php" }
 *         }
 *     }
 * }
 * ```
 *
 * A file that is a string is the source of a `managed` file. A migration that is
 * a string is a PHP script.
 */
final readonly class PackageScaffold
{
    public const string EXTRA_KEY = 'foehn-scaffold';

    /**
     * @param string                      $package The name of the package.
     * @param array<string, ScaffoldFile> $files      The files, by destination.
     * @param list<Migration>             $migrations The migrations, oldest version first.
     */
    public function __construct(
        public string $package,
        public array $files,
        public array $migrations = [],
    ) {}

    /**
     * Read the declaration of a package from its `extra`. A package with no
     * declaration ships no file.
     *
     * @param array<array-key, mixed> $extra
     */
    public static function fromExtra(string $package, array $extra): self
    {
        $config = $extra[self::EXTRA_KEY] ?? [];

        if (!is_array($config)) {
            throw new ScaffoldException(sprintf('%s: extra.%s must be an object.', $package, self::EXTRA_KEY));
        }

        $declared = $config['files'] ?? [];

        if (!is_array($declared)) {
            throw new ScaffoldException(sprintf('%s: extra.%s.files must be an object.', $package, self::EXTRA_KEY));
        }

        $files = [];

        foreach ($declared as $destination => $declaration) {
            $file = self::file((string) $destination, $declaration, $package);
            $files[$file->destination] = $file;
        }

        $migrations = $config['migrations'] ?? [];

        if (!is_array($migrations)) {
            throw new ScaffoldException(sprintf(
                '%s: extra.%s.migrations must be an object.',
                $package,
                self::EXTRA_KEY,
            ));
        }

        $parsed = [];

        foreach ($migrations as $version => $declaration) {
            $parsed[] = Migration::fromDeclaration($package, (string) $version, $declaration);
        }

        usort($parsed, static fn(Migration $one, Migration $other): int => version_compare(
            $one->normalizedVersion,
            $other->normalizedVersion,
        ));

        return new self($package, $files, $parsed);
    }

    public function isEmpty(): bool
    {
        return $this->files === [] && $this->migrations === [];
    }

    /**
     * The migrations of an update from `$from` to `$to`: after `$from`, and not
     * after `$to`, oldest first. Both are versions normalized by Composer.
     *
     * @return list<Migration>
     */
    public function migrationsBetween(string $from, string $to): array
    {
        return array_values(array_filter(
            $this->migrations,
            static fn(Migration $migration): bool => (
                Comparator::greaterThan($migration->normalizedVersion, $from)
                && Comparator::lessThanOrEqualTo($migration->normalizedVersion, $to)
            ),
        ));
    }

    private static function file(string $destination, mixed $declaration, string $package): ScaffoldFile
    {
        if (is_string($declaration)) {
            $declaration = ['source' => $declaration];
        }

        if (!is_array($declaration) || !is_string($declaration['source'] ?? null)) {
            throw new ScaffoldException(sprintf(
                '%s: the file "%s" needs a "source" path in the package.',
                $package,
                $destination,
            ));
        }

        $mode = Mode::tryFrom((string) ($declaration['mode'] ?? Mode::Managed->value));

        if ($mode === null) {
            throw new ScaffoldException(sprintf(
                '%s: the mode of "%s" must be "managed", "seed" or "merge".',
                $package,
                $destination,
            ));
        }

        return new ScaffoldFile(
            destination: ScaffoldFile::relativePath($destination, $package),
            source: ScaffoldFile::relativePath($declaration['source'], $package),
            mode: $mode,
            package: $package,
        );
    }
}
