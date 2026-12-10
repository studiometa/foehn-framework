<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Console\Commands;

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Helpers\Env;
use Studiometa\Foehn\Migrations\MigrateCommand;
use Studiometa\Foehn\Verification\VerifyCommand;
use Tempest\Container\Container;

#[AsCliCommand(name: 'deploy', description: 'Run the Føhn steps of a deploy, in order', longDescription: <<<'DOC'
    ## DESCRIPTION

    Runs the steps of Føhn that a deploy needs, in this order:

    1. `foehn salts:generate --yes`: write the security keys that are missing.
    2. `core update-db`: run the database upgrade of a new WordPress version.
    3. `foehn migrate --force`: run the pending migrations.
    4. `foehn discovery:clear`: clear the discovery cache.
    5. `foehn cache:clear`: clear the page cache and the Twig cache.
    6. `foehn cache:warm --sync`: fill the page cache from the sitemap. Only with --warm.
    7. `foehn verify --profile=<profile>`: the release gate.

    Each step is the WP-CLI command of the same name, run in this process. Run it
    after `composer install`, after the new code is on the server.

    The command stops at the first step that fails, with the exit status of that
    step: 1 for most failures, 2 when verify could not reach a verdict.

    It runs in production with no --force: it is the deploy. The migrate step
    runs as `migrate --force` does.

    Without --profile, the verify step runs the `production` profile when
    wp_get_environment_type() is 'production', and is skipped in the other
    environments.

    WordPress must be installed. Føhn boots with the theme, and WP-CLI stops
    before the theme loads on a site with no database tables. A deploy script
    checks `wp core is-installed` first.

    ## OPTIONS

    [--profile=<profile>]
    : The verification profile of the verify step: `production` or `updates`.
    Default: `production` in production, no verify step in the other environments.

    [--output=<path>]
    : Where verify writes its JSON report. Required with --profile=updates.

    [--warm]
    : Fill the page cache from the sitemap after it is cleared, with
    `cache:warm --sync`. Skipped when the page cache is off in this environment.

    [--dry-run]
    : Run nothing. List the steps, in order.

    ## EXAMPLES

        # After composer install, on a production server
        wp foehn deploy

        # Fill the page cache again before the release gate
        wp foehn deploy --warm

        # A preview environment, with the report CI keeps
        wp foehn deploy --profile=updates --output=build/foehn-verification.json

        # The steps this site would run
        wp foehn deploy --dry-run
    DOC)]
final readonly class DeployCommand implements CliCommandInterface
{
    public function __construct(
        private WpCli $cli,
        private Container $container,
        private PageCacheConfig $pageCache,
    ) {}

    /**
     * @param array<int, string> $args
     * @param array<string, mixed> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $steps = $this->steps($assocArgs);
        $dryRun = ($assocArgs['dry-run'] ?? null) !== null;
        $count = count(array_filter($steps, static fn(array $step): bool => $step['skip'] === null));

        if ($dryRun) {
            $this->cli->log('Would run, in order:');
        }

        $number = 0;

        foreach ($steps as $step) {
            $command = self::describe($step);

            if ($step['skip'] !== null) {
                $this->cli->log(sprintf('Skipped: wp %s (%s)', $command, $step['skip']));

                continue;
            }

            $number++;

            if ($dryRun) {
                $this->cli->log(sprintf('  %d. wp %s', $number, $command));

                continue;
            }

            $this->cli->log('');
            $this->cli->log($this->cli->colorize(sprintf('%%B[%d/%d] wp %s%%n', $number, $count, $command)));

            // A step that fails ends the process: WP_CLI::error() exits 1, and verify
            // halts with its own status. So the steps after it do not run.
            if ($step['class'] === null) {
                $this->cli->runcommand($command);

                continue;
            }

            $handler = $this->container->get($step['class']);
            // WP-CLI gives a flag as `true`, not as a string, and the commands read a flag
            // with `!== null`. The options of a step are the ones WP-CLI would give.
            // @mago-expect analysis:less-specific-nested-argument-type
            $handler([], $step['options']);
        }

        if ($dryRun) {
            return;
        }

        $this->cli->log('');
        $this->cli->success(sprintf('Deploy steps done (%d).', $count));
    }

    /**
     * The steps, in order. A step with a `skip` reason does not run. A step with no
     * class is a WP-CLI command of WordPress, not of Føhn.
     *
     * @param array<string, mixed> $assocArgs
     * @return list<array{name: string, class: class-string<CliCommandInterface>|null, options: array<string, mixed>, skip: string|null}>
     */
    public function steps(array $assocArgs): array
    {
        $profile = $assocArgs['profile'] ?? null;

        if (!is_string($profile) || $profile === '') {
            $profile = Env::isProduction() ? 'production' : null;
        }

        $verify = $profile === null ? [] : ['profile' => $profile];
        $output = $assocArgs['output'] ?? null;

        if ($profile !== null && is_string($output) && $output !== '') {
            $verify['output'] = $output;
        }

        $steps = [
            self::step('salts:generate', SaltsGenerateCommand::class, ['yes' => true]),
            self::step('core update-db', null),
            self::step('migrate', MigrateCommand::class, ['force' => true]),
            self::step('discovery:clear', DiscoveryClearCommand::class),
            self::step('cache:clear', PageCacheClearCommand::class),
        ];

        if (($assocArgs['warm'] ?? null) !== null) {
            $steps[] = self::step(
                'cache:warm',
                PageCacheWarmCommand::class,
                ['sync' => true],
                $this->pageCache->enabled && $this->pageCache->allowsEnvironment()
                    ? null
                    : sprintf("the page cache is off in the '%s' environment", PageCacheConfig::environment()),
            );
        }

        $steps[] = self::step(
            'verify',
            VerifyCommand::class,
            $verify,
            $profile === null ? sprintf("no --profile, and the '%s' environment is not production", Env::get()) : null,
        );

        return $steps;
    }

    /**
     * @param class-string<CliCommandInterface>|null $class
     * @param array<string, mixed> $options
     * @return array{name: string, class: class-string<CliCommandInterface>|null, options: array<string, mixed>, skip: string|null}
     */
    private static function step(string $name, ?string $class, array $options = [], ?string $skip = null): array
    {
        return ['name' => $name, 'class' => $class, 'options' => $options, 'skip' => $skip];
    }

    /**
     * The step as the command a person would type, without `wp`.
     *
     * @param array{name: string, class: class-string<CliCommandInterface>|null, options: array<string, mixed>, skip: string|null} $step
     */
    private static function describe(array $step): string
    {
        $parts = [$step['class'] === null ? $step['name'] : 'foehn ' . $step['name']];

        foreach ($step['options'] as $option => $value) {
            $parts[] = $value === true ? '--' . $option : sprintf('--%s=%s', $option, (string) $value);
        }

        return implode(' ', $parts);
    }
}
