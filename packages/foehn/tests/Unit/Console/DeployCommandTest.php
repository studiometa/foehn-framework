<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\Commands\DeployCommand;
use Studiometa\Foehn\Console\Commands\DiscoveryClearCommand;
use Studiometa\Foehn\Console\Commands\PageCacheClearCommand;
use Studiometa\Foehn\Console\Commands\PageCacheWarmCommand;
use Studiometa\Foehn\Console\Commands\SaltsGenerateCommand;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Migrations\MigrateCommand;
use Studiometa\Foehn\Verification\VerifyCommand;

/**
 * The deploy command, with each step replaced by a command that records its call.
 */
function deployCommand(?PageCacheConfig $pageCache = null): DeployCommand
{
    $container = bootTestContainer();
    $GLOBALS['deploy_steps'] = [];

    foreach ([
        SaltsGenerateCommand::class,
        MigrateCommand::class,
        DiscoveryClearCommand::class,
        PageCacheClearCommand::class,
        PageCacheWarmCommand::class,
        VerifyCommand::class,
    ] as $class) {
        $container->singleton($class, static fn() => new class($class) implements CliCommandInterface {
            public function __construct(
                private string $class,
            ) {}

            public function __invoke(array $args, array $assocArgs): void
            {
                $GLOBALS['deploy_steps'][] = [$this->class, $assocArgs];
            }
        });
    }

    return new DeployCommand(new WpCli(), $container, $pageCache ?? new PageCacheConfig(enabled: true));
}

/**
 * @return list<string>
 */
function deployMessages(string $call): array
{
    return array_column(array_column(wp_stub_get_calls($call), 'args'), 'message');
}

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['wp_stub_environment_type'] = 'production';
});

afterEach(function () {
    unset($GLOBALS['deploy_steps']);
    tearDownTestContainer();
});

describe('wp foehn deploy', function () {
    it('is registered as foehn deploy, and runs in production without --force', function () {
        $attribute = new ReflectionClass(DeployCommand::class)->getAttributes(AsCliCommand::class)[0]->newInstance();

        expect($attribute->name)->toBe('deploy');
        expect($attribute->writes)->toBeFalse();
    });

    it('runs each step in order, with the options of a deploy', function () {
        deployCommand()([], []);

        expect($GLOBALS['deploy_steps'])->toBe([
            [SaltsGenerateCommand::class, ['yes' => true]],
            [MigrateCommand::class, ['force' => true]],
            [DiscoveryClearCommand::class, []],
            [PageCacheClearCommand::class, []],
            [VerifyCommand::class, ['profile' => 'production']],
        ]);
        expect(deployMessages('wp_cli_success'))->toBe(['Deploy steps done (5).']);
    });

    it('names each step before it runs', function () {
        deployCommand()([], []);

        $logged = implode("\n", deployMessages('wp_cli_log'));

        expect($logged)->toContain('[1/5] wp foehn salts:generate --yes');
        expect($logged)->toContain('[2/5] wp foehn migrate --force');
        expect($logged)->toContain('[5/5] wp foehn verify --profile=production');
    });

    it('warms the page cache between the clear and the verify step with --warm', function () {
        deployCommand()([], ['warm' => true]);

        expect(array_column($GLOBALS['deploy_steps'], 0))->toBe([
            SaltsGenerateCommand::class,
            MigrateCommand::class,
            DiscoveryClearCommand::class,
            PageCacheClearCommand::class,
            PageCacheWarmCommand::class,
            VerifyCommand::class,
        ]);
        expect($GLOBALS['deploy_steps'][4][1])->toBe(['sync' => true]);
    });

    it('skips the warm step when the page cache is off', function () {
        deployCommand(new PageCacheConfig(enabled: false))([], ['warm' => true]);

        expect(array_column($GLOBALS['deploy_steps'], 0))->not->toContain(PageCacheWarmCommand::class);
        expect(implode("\n", deployMessages('wp_cli_log')))
            ->toContain("Skipped: wp foehn cache:warm --sync (the page cache is off in the 'production' environment)");
    });

    it('skips the verify step outside production when no profile is given', function () {
        $GLOBALS['wp_stub_environment_type'] = 'staging';

        deployCommand()([], []);

        expect(array_column($GLOBALS['deploy_steps'], 0))->not->toContain(VerifyCommand::class);
        expect(deployMessages('wp_cli_success'))->toBe(['Deploy steps done (4).']);
    });

    it('passes the profile and the report path to verify', function () {
        $GLOBALS['wp_stub_environment_type'] = 'staging';

        deployCommand()([], ['profile' => 'updates', 'output' => 'build/foehn-verification.json']);

        expect(end($GLOBALS['deploy_steps']))->toBe([
            VerifyCommand::class,
            ['profile' => 'updates', 'output' => 'build/foehn-verification.json'],
        ]);
    });

    it('lists the steps and runs nothing with --dry-run', function () {
        deployCommand()([], ['dry-run' => true]);

        expect($GLOBALS['deploy_steps'])->toBe([]);
        expect(deployMessages('wp_cli_log'))->toBe([
            'Would run, in order:',
            '  1. wp foehn salts:generate --yes',
            '  2. wp foehn migrate --force',
            '  3. wp foehn discovery:clear',
            '  4. wp foehn cache:clear',
            '  5. wp foehn verify --profile=production',
        ]);
        expect(wp_stub_get_calls('wp_cli_success'))->toBe([]);
    });
});
