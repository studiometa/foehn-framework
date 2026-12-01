<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Console\Commands;

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\GenerationRequest;
use Studiometa\Foehn\Console\Scaffolder;
use Studiometa\Foehn\Console\Stubs\MigrationStub;
use Studiometa\Foehn\Console\WpCli;

use function Tempest\Support\str;

#[AsCliCommand(name: 'make:migration', description: 'Create a new migration class', longDescription: <<<'DOC'
    ## DESCRIPTION

    Creates a class that implements MigratesUp in `Migrations/`. `wp foehn migrate`
    runs it once on each site, in the release that ships it.

    The name of the migration is today's date and the snake case of the name you
    give: `wp foehn make:migration rename-event-date` writes
    `Migrations/RenameEventDate.php` with the name `2026-12-01_rename_event_date`.
    Migrations run in natural order of this name.

    The generated up() moves an option and does nothing when the old option does
    not exist. Keep up() idempotent when you edit it.

    ## OPTIONS

    <name>
    : What the migration does (e.g., 'rename-event-date', 'RebuildSearchIndex')

    [--force]
    : Overwrite an existing file. Also lets the command run in the production environment

    [--dry-run]
    : Write nothing. Show the file that would be written, or report that it exists

    [--format=<format>]
    : Output format. text (default) or json. json prints the written files, their status and the next steps

    ## EXAMPLES

        # Create a migration that renames a meta key
        wp foehn make:migration rename-event-date

        # Preview what would be created
        wp foehn make:migration rename-event-date --dry-run --format=json
    DOC, writes: true)]
final class MakeMigrationCommand implements CliCommandInterface
{
    public function __construct(
        private readonly WpCli $cli,
        private readonly Scaffolder $scaffolder,
    ) {}

    public function __invoke(array $args, array $assocArgs): void
    {
        $name = $args[0] ?? null;

        if ($name === null) {
            $this->cli->error('Please provide a migration name.');

            return;
        }

        $className = str($name)->pascal()->toString();
        $migration = gmdate('Y-m-d') . '_' . str($name)->snake()->toString();

        $this->scaffolder->scaffold(
            new GenerationRequest(
                stub: MigrationStub::class,
                subdirectory: 'Migrations',
                className: $className,
                replacements: [
                    'DummyMigration' => $className,
                    "'0000-00-00_dummy_migration'" => var_export($migration, true),
                ],
            ),
            $assocArgs,
            'Migration created',
            [
                "Edit {$className}::up() to change the data. Keep it idempotent: a site built by wp foehn seed runs it on current data.",
                'See what would run: wp foehn migrate --dry-run',
                'Run it: wp foehn migrate',
            ],
        );
    }
}
