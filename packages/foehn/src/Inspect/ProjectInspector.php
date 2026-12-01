<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Inspect;

use InvalidArgumentException;
use Studiometa\Foehn\Contracts\MigratesUp;
use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Studiometa\Foehn\Migrations\MigrationCatalog;
use Studiometa\Foehn\Migrations\MigrationHistory;
use Studiometa\Foehn\Seeders\SeederCatalog;
use Tempest\Container\Container;

/**
 * The project model: what a Føhn project declares, as plain data.
 *
 * Built from the items discovery already collected, so it reads the attributes the
 * code declares, and it registers nothing. Only plugins, theme supports, the Twig
 * files, the Vite build and the migrations that ran come from WordPress or the
 * filesystem, because no attribute declares them, and the context keys a class adds
 * are read from its source (see ContextKeys).
 *
 * `wp foehn inspect` renders it. It holds no WP-CLI code so that another adapter can
 * hand the same model to a coding agent by other means.
 */
final readonly class ProjectInspector
{
    /** @var list<string> Section names, in report order */
    public const array SECTIONS = [
        'problems',
        'post-types',
        'taxonomies',
        'settings',
        'blocks',
        'patterns',
        'bindings',
        'templates',
        'views',
        'context-providers',
        'menus',
        'image-sizes',
        'rewrite-rules',
        'rest-routes',
        'cli-commands',
        'seeders',
        'migrations',
        'plugins',
        'theme-supports',
        'vite',
    ];

    private ContentTypes $contentTypes;

    private Registrations $registrations;

    private Templates $templates;

    private Environment $environment;

    private SeederCatalog $seeders;

    private MigrationCatalog $migrations;

    public function __construct(
        private DiscoveryRunner $runner,
        Container $container,
    ) {
        $items = new DiscoveredItems($runner);

        $this->contentTypes = new ContentTypes($items);
        $this->registrations = new Registrations($items);
        $this->templates = new Templates($items);
        $this->environment = new Environment();
        $this->seeders = new SeederCatalog($runner);
        $this->migrations = new MigrationCatalog($runner, $container);
    }

    /**
     * Every section, keyed by name.
     *
     * @return array<string, array<mixed>>
     */
    public function all(): array
    {
        $report = [];

        foreach (self::SECTIONS as $name) {
            $report[$name] = $this->section($name);
        }

        return $report;
    }

    /**
     * What each section holds, by name: the name of each row, in report order.
     *
     * Short enough to read whole, so it is where a reader starts and picks the
     * sections to read in full.
     *
     * @return array<string, list<string>>
     */
    public function summary(): array
    {
        $summary = [];

        foreach (self::SECTIONS as $name) {
            $summary[$name] = self::names($name, $this->section($name));
        }

        return $summary;
    }

    /**
     * One section: a list of rows, or for `templates`, `views` and `vite` a record
     * that holds its rows next to what they share.
     *
     * @return array<mixed>
     * @throws InvalidArgumentException When the section does not exist
     */
    public function section(string $name): array
    {
        return match ($name) {
            'problems' => $this->problems(),
            'post-types' => $this->contentTypes->postTypes(),
            'taxonomies' => $this->contentTypes->taxonomies(),
            'settings' => $this->registrations->settings(),
            'blocks' => $this->registrations->blocks(),
            'patterns' => $this->registrations->patterns(),
            'bindings' => $this->registrations->bindings(),
            'templates' => $this->templates->templates(),
            'views' => $this->templates->views(),
            'context-providers' => $this->templates->contextProviders(),
            'menus' => $this->registrations->menus(),
            'image-sizes' => $this->registrations->imageSizes(),
            'rewrite-rules' => $this->registrations->rewriteRules(),
            'rest-routes' => $this->registrations->restRoutes(),
            'cli-commands' => $this->registrations->cliCommands(),
            'seeders' => $this->seeders(),
            'migrations' => $this->migrations(),
            'plugins' => $this->environment->plugins(),
            'theme-supports' => $this->environment->themeSupports(),
            'vite' => $this->environment->vite(),
            default => throw new InvalidArgumentException(sprintf(
                "Unknown section '%s'. Available sections: %s.",
                $name,
                implode(', ', self::SECTIONS),
            )),
        };
    }

    /**
     * The name of each row of a section: the field a reader asks for it by.
     *
     * @param array<mixed> $data
     * @return list<string>
     */
    private static function names(string $section, array $data): array
    {
        // The sections that are records hold their rows under one key.
        $rows = match ($section) {
            'templates' => $data['templates'] ?? [],
            'views' => $data['views'] ?? [],
            'vite' => $data['entries'] ?? [],
            default => $data,
        };
        $names = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row)) {
                continue;
            }

            $names[] = (string) match ($section) {
                'problems' => $row['class'] . ' ' . $row['attribute'],
                'settings' => $row['page'],
                'templates' => $row['template'],
                'views' => $row['view'],
                'context-providers' => $row['class'],
                'menus' => $row['location'],
                'rewrite-rules' => $row['regex'],
                'rest-routes' => $row['method'] . ' ' . $row['path'],
                'cli-commands' => $row['command'],
                'seeders' => $row['class'],
                'theme-supports' => $row['feature'],
                'vite' => $row['entry'],
                default => $row['name'],
            };
        }

        return $names;
    }

    /**
     * What the project declares and WordPress will not register: the classes
     * discovery skipped, then the post type and taxonomy links that point at
     * nothing. Each row gives the class, the attribute, the reason and, when the
     * cause is known, the fix.
     *
     * @return list<array{class: string, attribute: string, reason: string, fix: string|null}>
     */
    private function problems(): array
    {
        return [...$this->runner->problems(), ...$this->contentTypes->problems(), ...$this->migrationProblems()];
    }

    /**
     * The migrations that share a name with another one: `wp foehn migrate` runs none.
     *
     * @return list<array{class: string, attribute: string, reason: string, fix: string|null}>
     */
    private function migrationProblems(): array
    {
        $problems = [];

        foreach (MigrationCatalog::duplicates($this->migrations->all()) as $name => $classes) {
            foreach ($classes as $class) {
                $problems[] = [
                    'class' => $class,
                    'attribute' => 'MigratesUp',
                    'reason' => sprintf(
                        "%s has the migration name '%s', as %s, so `wp foehn migrate` runs no migration.",
                        $class,
                        $name,
                        implode(' and ', array_values(array_diff($classes, [$class]))),
                    ),
                    'fix' => sprintf("Give %s a name of its own: today's date and what it does.", $class),
                ];
            }
        }

        return $problems;
    }

    /**
     * The migrations, in the order `wp foehn migrate` runs them, with the time each one
     * ran on this site, or null when it is pending.
     *
     * @return list<array{name: string, class: string, status: string, ranAt: string|null}>
     */
    private function migrations(): array
    {
        $ran = new MigrationHistory()->all();

        return array_map(static fn(MigratesUp $migration): array => [
            'name' => $migration->name,
            'class' => $migration::class,
            'status' => array_key_exists($migration->name, $ran) ? 'run' : 'pending',
            'ranAt' => $ran[$migration->name] ?? null,
        ], $this->migrations->all());
    }

    /**
     * The seeders, in the order `wp foehn seed` runs them.
     *
     * @return list<array{class: string, order: int, description: string}>
     */
    private function seeders(): array
    {
        return array_map(static fn(array $seeder): array => [
            'class' => $seeder['className'],
            'order' => $seeder['attribute']->order,
            'description' => $seeder['attribute']->description,
        ], $this->seeders->all());
    }
}
