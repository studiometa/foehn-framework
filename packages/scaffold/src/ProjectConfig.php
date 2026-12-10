<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

/**
 * What the project changes in `extra.foehn-scaffold` of its root `composer.json`.
 *
 * ```json
 * "extra": {
 *     "foehn-scaffold": {
 *         "files": {
 *             ".gitlab-ci.yml": false,
 *             "mago.toml": { "mode": "seed" }
 *         },
 *         "allowed-packages": ["acme/wordpress-layer", "acme/tools-*"]
 *     }
 * }
 * ```
 *
 * `false` opts a file out: the scaffold never writes it. A `mode` replaces the
 * mode that the package gives.
 *
 * Only the allowed packages write files and run migrations: the packages named
 * `studiometa/foehn-*`, and the packages of `allowed-packages`. A name of
 * `allowed-packages` can have the `*` wildcard of `fnmatch()`.
 */
final readonly class ProjectConfig
{
    /** The packages that are allowed with no configuration. */
    public const string DEFAULT_ALLOWED = 'studiometa/foehn-*';

    /**
     * @param list<string>        $excluded        The destinations that the project opts out.
     * @param array<string, Mode> $modes           The modes that the project sets, by destination.
     * @param list<string>        $allowedPackages The other packages that the project allows, names or `fnmatch()` patterns.
     */
    public function __construct(
        public array $excluded = [],
        public array $modes = [],
        public array $allowedPackages = [],
    ) {}

    /**
     * @param array<array-key, mixed> $extra The `extra` of the root package.
     */
    public static function fromExtra(array $extra): self
    {
        $config = $extra[PackageScaffold::EXTRA_KEY] ?? [];
        $files = is_array($config) ? $config['files'] ?? [] : null;

        if (!is_array($files)) {
            throw new ScaffoldException(sprintf(
                'The root package: extra.%s.files must be an object.',
                PackageScaffold::EXTRA_KEY,
            ));
        }

        $excluded = [];
        $modes = [];

        foreach ($files as $destination => $override) {
            $destination = ScaffoldFile::relativePath((string) $destination, 'The root package');

            if ($override === false) {
                $excluded[] = $destination;

                continue;
            }

            $mode = is_array($override) ? Mode::tryFrom((string) ($override['mode'] ?? '')) : null;

            if ($mode === null) {
                throw new ScaffoldException(sprintf(
                    'The root package: "%s" must be false or { "mode": "managed|seed|merge" }.',
                    $destination,
                ));
            }

            $modes[$destination] = $mode;
        }

        return new self($excluded, $modes, self::allowedPackages($config));
    }

    /**
     * Whether a package can write files and run migrations in the project.
     */
    public function isAllowed(string $package): bool
    {
        foreach ([self::DEFAULT_ALLOWED, ...$this->allowedPackages] as $pattern) {
            if ($pattern === $package || fnmatch($pattern, $package)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function allowedPackages(mixed $config): array
    {
        $allowed = is_array($config) ? $config['allowed-packages'] ?? [] : [];

        if (!is_array($allowed) || !array_is_list($allowed) || array_filter($allowed, is_string(...)) !== $allowed) {
            throw new ScaffoldException(sprintf(
                'The root package: extra.%s.allowed-packages must be a list of package names.',
                PackageScaffold::EXTRA_KEY,
            ));
        }

        return $allowed;
    }

    public function isExcluded(string $destination): bool
    {
        return in_array($destination, $this->excluded, true);
    }

    public function modeOf(ScaffoldFile $file): Mode
    {
        return $this->modes[$file->destination] ?? $file->mode;
    }
}
