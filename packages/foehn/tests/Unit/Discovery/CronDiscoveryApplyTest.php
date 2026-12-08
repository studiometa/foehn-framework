<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\CronDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Studiometa\Foehn\Jobs\CronMonitor;
use Studiometa\Foehn\Jobs\JobRegistry;
use Studiometa\Foehn\Jobs\JobRunner;
use Tests\Fixtures\CronFixture;
use Tests\Fixtures\CronMonitorFixture;
use Tests\Fixtures\CronMonitorSlugFixture;

beforeEach(function () {
    wp_stub_reset();
    $this->container = bootTestContainer();
    $this->location = testDiscoveryLocation();
    $this->registry = new JobRegistry();
    $this->runner = new JobRunner($this->registry, $this->container);
    $this->discovery = new CronDiscovery($this->registry, $this->runner, new DiscoveryProblems());
});

afterEach(fn() => tearDownTestContainer());

describe('CronDiscovery apply callback', function () {
    it('registers JobRunner::runCron(), not a closure, for the hook of the cron', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronFixture::class));
        $this->discovery->apply();

        $callbacks = array_column(array_column(wp_stub_get_calls('add_action'), 'args'), 'callback', 'hook');

        expect($callbacks['foehn/tests/fixtures/cron_fixture'])->toBe([$this->runner, 'runCron']);
        expect($callbacks['action_scheduler_begin_execute'])->toBe([$this->runner, 'beginAction']);
        expect($this->registry->getCrons('foehn/tests/fixtures/cron_fixture'))->toBe([[
            'className' => CronFixture::class,
            'group' => 'foehn',
            'monitor' => null,
        ]]);
    });

    it('registers the cron monitor with the schedule of the attribute', function () {
        loadActionSchedulerSchedules();
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronMonitorFixture::class));
        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(CronMonitorSlugFixture::class),
        );
        $this->discovery->apply();

        expect($this->registry->getCrons('foehn/tests/fixtures/cron_monitor_fixture')[0]['monitor'] ?? null)
            ->toEqual(new CronMonitor('foehn-tests-fixtures-cron_monitor_fixture', 3600, null));
        expect($this->registry->getCrons('foehn/tests/fixtures/cron_monitor_slug_fixture')[0]['monitor'] ?? null)
            ->toEqual(new CronMonitor('nightly-import', null, '0 3 * * *'));
    });

    it('invokes the cron class when the action fires', function () {
        $invoked = false;
        $instance = new class($invoked) {
            public function __construct(
                private bool &$invoked,
            ) {}

            public function __invoke(): void
            {
                $this->invoked = true;
            }
        };
        $this->container->singleton(CronFixture::class, fn() => $instance);

        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronFixture::class));
        $this->discovery->apply();

        $callbacks = array_column(array_column(wp_stub_get_calls('add_action'), 'args'), 'callback', 'hook');
        $GLOBALS['wp_stub_current_action'] = 'foehn/tests/fixtures/cron_fixture';
        $callbacks['foehn/tests/fixtures/cron_fixture']();

        expect($invoked)->toBeTrue();
    });
});
