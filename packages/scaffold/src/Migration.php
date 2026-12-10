<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

use Composer\Semver\VersionParser;
use UnexpectedValueException;

/**
 * A change of the project files that a package version needs, and that no file
 * mode can express, such as a config key that moved.
 *
 * A package declares its migrations by version. An update from version A to
 * version B runs each migration whose version is after A and not after B. The
 * versions come from `composer.lock`, so the project stores nothing: the next
 * update starts from B, and does not run these migrations again.
 */
final readonly class Migration
{
    /**
     * @param string        $package The name of the package.
     * @param string        $version The version of the package that needs the migration, as declared.
     * @param string        $normalizedVersion The version, normalized by Composer.
     * @param MigrationType $type    How the migration runs.
     * @param string        $path    The PHP script or the Rector configuration, relative to the package.
     */
    public function __construct(
        public string $package,
        public string $version,
        public string $normalizedVersion,
        public MigrationType $type,
        public string $path,
    ) {}

    /**
     * Read one migration of a declaration: a path to a PHP script, or an object
     * with a `php` or a `rector` path.
     */
    public static function fromDeclaration(string $package, string $version, mixed $declaration): self
    {
        try {
            $normalized = new VersionParser()->normalize($version);
        } catch (UnexpectedValueException) {
            throw new ScaffoldException(sprintf(
                '%s: the migration version "%s" is not a version.',
                $package,
                $version,
            ));
        }

        if (is_string($declaration)) {
            $declaration = [MigrationType::Php->value => $declaration];
        }

        $types = is_array($declaration) ? array_intersect_key($declaration, array_flip(['php', 'rector'])) : [];

        if (count($types) !== 1 || !is_string(reset($types))) {
            throw new ScaffoldException(sprintf(
                '%s: the migration %s must be a path, or an object with one "php" or "rector" path.',
                $package,
                $version,
            ));
        }

        return new self(
            package: $package,
            version: $version,
            normalizedVersion: $normalized,
            type: MigrationType::from((string) key($types)),
            path: ScaffoldFile::relativePath((string) reset($types), $package),
        );
    }
}
