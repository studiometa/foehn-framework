<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

/**
 * What one package declares in `extra.foehn-scaffold` of its `composer.json`.
 *
 * ```json
 * "extra": {
 *     "foehn-scaffold": {
 *         "files": {
 *             "nginx/foehn.conf": "scaffold/nginx/foehn.conf",
 *             "mago.toml": { "source": "scaffold/mago.toml", "mode": "merge" }
 *         }
 *     }
 * }
 * ```
 *
 * A string is the source of a `managed` file.
 */
final readonly class PackageScaffold
{
    public const string EXTRA_KEY = 'foehn-scaffold';

    /**
     * @param string                      $package The name of the package.
     * @param array<string, ScaffoldFile> $files   The files, by destination.
     */
    public function __construct(
        public string $package,
        public array $files,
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

        return new self($package, $files);
    }

    public function isEmpty(): bool
    {
        return $this->files === [];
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
