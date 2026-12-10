<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

use Composer\IO\IOInterface;
use Symfony\Component\Process\Process;

/**
 * Run the migrations of an update, in the project root.
 *
 * Each migration runs in its own process: a PHP script must not run inside the
 * Composer process, with the classes of Composer loaded.
 */
final class MigrationRunner
{
    /**
     * @param string $binDir The `bin-dir` of the project, for Rector.
     */
    public function __construct(
        private readonly IOInterface $io,
        private readonly string $projectRoot,
        private readonly string $binDir,
        private readonly string $php = PHP_BINARY,
    ) {}

    /**
     * Run a migration of a package, and stop on the first failure.
     *
     * @param string $packagePath The directory of the new version of the package.
     * @param string $from        The previous version of the package.
     * @param string $to          The new version of the package.
     */
    public function run(Migration $migration, string $packagePath, string $from, string $to): void
    {
        $path = $packagePath . '/' . $migration->path;

        if (!is_file($path)) {
            throw new ScaffoldException(sprintf(
                '%s: the migration %s "%s" does not exist.',
                $migration->package,
                $migration->version,
                $migration->path,
            ));
        }

        $this->io->write(sprintf(
            '  Migration: %s %s (%s)',
            $migration->package,
            $migration->version,
            $migration->type->value,
        ));

        $process = new Process(
            $this->command($migration, $path),
            $this->projectRoot,
            [
                'FOEHN_SCAFFOLD_PACKAGE' => $migration->package,
                'FOEHN_SCAFFOLD_VERSION' => $migration->version,
                'FOEHN_SCAFFOLD_FROM' => $from,
                'FOEHN_SCAFFOLD_TO' => $to,
                'FOEHN_SCAFFOLD_PACKAGE_DIR' => $packagePath,
            ],
            null,
            null,
        );

        $code = $process->run(function (string $type, string $buffer): void {
            $type === Process::ERR ? $this->io->writeErrorRaw($buffer, false) : $this->io->writeRaw($buffer, false);
        });

        if ($code !== 0) {
            throw new ScaffoldException(sprintf(
                '%s: the migration %s failed with the exit code %d. The scaffold files are written. Correct the problem, and run the migration again.',
                $migration->package,
                $migration->version,
                $code,
            ));
        }
    }

    /**
     * @return list<string>
     */
    private function command(Migration $migration, string $path): array
    {
        if ($migration->type === MigrationType::Php) {
            return [$this->php, $path];
        }

        $rector = $this->binDir . '/rector';

        if (!is_file($rector)) {
            throw new ScaffoldException(sprintf(
                '%s: the migration %s needs Rector. Run composer require --dev rector/rector.',
                $migration->package,
                $migration->version,
            ));
        }

        return [$this->php, $rector, 'process', '--config=' . $path, '--no-progress-bar', '--no-diffs'];
    }
}
