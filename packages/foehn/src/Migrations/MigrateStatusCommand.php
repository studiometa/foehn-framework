<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Migrations;

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;

#[AsCliCommand(name: 'migrate:status', description: 'List the migrations, run or pending', longDescription: <<<'DOC'
    ## DESCRIPTION

    Lists each migration of the project, in the order `wp foehn migrate` runs
    them: `run` with the time it ran on this site, or `pending`.

    It also lists as `missing` each name in the history that no class has now,
    for example a migration that was deleted after it ran. This is information
    only: a missing migration does not stop `wp foehn migrate`.

    The command reads the `foehn_migrations` option and changes nothing.

    ## EXAMPLES

        wp foehn migrate:status
    DOC)]
final readonly class MigrateStatusCommand implements CliCommandInterface
{
    public function __construct(
        private WpCli $cli,
        private MigrationCatalog $catalog,
        private MigrationHistory $history,
    ) {}

    /**
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $migrations = $this->catalog->all();
        $ran = $this->history->all();

        if ($migrations === [] && $ran === []) {
            $this->cli->log('No migrations found. Create one with: wp foehn make:migration <name>');

            return;
        }

        $counts = ['run' => 0, 'pending' => 0, 'missing' => 0];
        $names = [];

        foreach ($migrations as $migration) {
            $names[$migration->name] = true;
            $ranAt = $ran[$migration->name] ?? null;
            $status = $ranAt === null ? 'pending' : 'run';
            $counts[$status]++;

            $this->cli->log(self::row($status, $ranAt, $migration->name, $migration::class));
        }

        foreach ($ran as $name => $ranAt) {
            if (array_key_exists($name, $names)) {
                continue;
            }

            $counts['missing']++;
            $this->cli->log(self::row('missing', $ranAt, $name, 'no class has this name'));
        }

        $this->cli->line('');
        $this->cli->log(sprintf(
            '%d run, %d pending, %d missing.',
            $counts['run'],
            $counts['pending'],
            $counts['missing'],
        ));

        $duplicates = MigrationCatalog::duplicates($migrations);

        if ($duplicates !== []) {
            $this->cli->warning(MigrateCommand::describeDuplicates($duplicates));
        }
    }

    private static function row(string $status, ?string $ranAt, string $name, string $detail): string
    {
        return sprintf('%-8s %-25s %s  %s', $status, $ranAt ?? '-', $name, $detail);
    }
}
