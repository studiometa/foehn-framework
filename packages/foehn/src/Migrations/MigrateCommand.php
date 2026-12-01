<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Migrations;

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Contracts\MigratesUp;
use Throwable;

#[AsCliCommand(name: 'migrate', description: 'Run the pending migrations', longDescription: <<<'DOC'
    ## DESCRIPTION

    Runs the migrations of the project that have not run on this site: the
    classes that implement MigratesUp. They run in natural order of their name,
    `Y-m-d_snake_name`. Create one with `wp foehn make:migration`.

    After a migration succeeds, its name and the time are recorded in the
    `foehn_migrations` option, and it does not run again. Run the command in the
    release step of each deploy, after the new code is on the server.

    The command stops with exit status 1 at the first migration that throws an
    exception, and names it. That migration is not recorded, so the next run
    tries it again. Two migrations with the same name stop the command before
    anything runs.

    A lock stops a second run while one runs. A lock older than one hour is
    stale, and the next run takes it over.

    In the production environment, the command does not run unless --force or
    --dry-run is given: migrations change the data of the site.

    ## OPTIONS

    [--dry-run]
    : Run nothing. List the pending migrations, in order.

    [--force]
    : Run in the production environment.

    ## EXAMPLES

        # Run the pending migrations
        wp foehn migrate

        # In the release step of a production deploy
        wp foehn migrate --force

        # List the pending migrations, in the order they run
        wp foehn migrate --dry-run
    DOC, writes: true)]
final readonly class MigrateCommand implements CliCommandInterface
{
    public function __construct(
        private WpCli $cli,
        private MigrationCatalog $catalog,
        private MigrationHistory $history,
        private MigrationLock $lock,
    ) {}

    /**
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $migrations = $this->catalog->all();

        if ($migrations === []) {
            $this->cli->log('No migrations found. Create one with: wp foehn make:migration <name>');

            return;
        }

        $duplicates = MigrationCatalog::duplicates($migrations);

        if ($duplicates !== []) {
            $this->cli->error(self::describeDuplicates($duplicates));

            return;
        }

        if (($assocArgs['dry-run'] ?? null) !== null) {
            $this->dryRun($this->history->pending($migrations));

            return;
        }

        if ($this->history->pending($migrations) === []) {
            $this->cli->success('Nothing to migrate.');

            return;
        }

        $token = $this->lock->acquire(time());

        if ($token === null) {
            $this->cli->error(sprintf(
                'Another `wp foehn migrate` is running: the %s option is set. A lock older than %d seconds is taken over.',
                MigrationLock::OPTION,
                MigrationLock::STALE_AFTER,
            ));

            return;
        }

        // WP_CLI::error() exits, and exit() skips a finally block. So the error is
        // reported after the lock is released, not inside the loop.
        try {
            [$count, $failure] = $this->run($migrations);
        } finally {
            $this->lock->release($token);
        }

        if ($failure !== null) {
            $this->cli->error($failure);

            return;
        }

        $this->cli->success(sprintf('%d %s run.', $count, $count === 1 ? 'migration' : 'migrations'));
    }

    /**
     * Run each pending migration, and record each one that succeeds.
     *
     * The history is read again here, with the lock held: another run can have
     * finished between the first read and the lock.
     *
     * @param list<MigratesUp> $migrations
     * @return array{int, string|null} The number of migrations run, and the error that stopped the run
     */
    private function run(array $migrations): array
    {
        $count = 0;

        foreach ($this->history->pending($migrations) as $migration) {
            $this->cli->log(sprintf('Migrating: %s  %s', $migration->name, $migration::class));

            try {
                $migration->up();
            } catch (Throwable $e) {
                return [$count, sprintf('%s (%s) failed: %s', $migration->name, $migration::class, $e->getMessage())];
            }

            try {
                $this->history->record($migration->name, time());
            } catch (Throwable $e) {
                return [
                    $count,
                    sprintf(
                        '%s (%s) ran, but it was not recorded, so the next run runs it again: %s',
                        $migration->name,
                        $migration::class,
                        $e->getMessage(),
                    ),
                ];
            }

            $count++;
        }

        return [$count, null];
    }

    /**
     * @param list<MigratesUp> $pending
     */
    private function dryRun(array $pending): void
    {
        if ($pending === []) {
            $this->cli->log('Nothing to migrate.');

            return;
        }

        $this->cli->log('Would run, in order:');

        foreach ($pending as $migration) {
            $this->cli->log(sprintf('  %s  %s', $migration->name, $migration::class));
        }
    }

    /**
     * @param array<string, list<class-string<MigratesUp>>> $duplicates
     */
    public static function describeDuplicates(array $duplicates): string
    {
        $lines = [];

        foreach ($duplicates as $name => $classes) {
            $lines[] = sprintf("'%s': %s", $name, implode(', ', $classes));
        }

        return sprintf("More than one migration has the same name, so `wp foehn migrate` runs none. Give each migration its own name.\n%s", implode(
            "\n",
            $lines,
        ));
    }
}
