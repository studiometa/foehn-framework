<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsCron;
use Studiometa\Foehn\Discovery\CronDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Studiometa\Foehn\Jobs\JobRegistry;
use Studiometa\Foehn\Jobs\JobRunner;
use Studiometa\Foehn\Jobs\SiteTimezoneCronSchedule;
use Tempest\Container\GenericContainer;
use Tests\Fixtures\CronCustomHookFixture;
use Tests\Fixtures\CronExpressionFixture;
use Tests\Fixtures\CronFixture;
use Tests\Fixtures\CronMonitorFixture;
use Tests\Fixtures\CronMonitorSlugFixture;
use Tests\Fixtures\InvalidCronExpressionFixture;
use Tests\Fixtures\InvalidCronFixture;
use Tests\Fixtures\NoAttributeFixture;

/**
 * A pending action for a hook, as as_get_scheduled_actions() returns it.
 */
function pendingCronAction(string $hook, ActionScheduler_Schedule $schedule): void
{
    $GLOBALS['wp_stub_as_scheduled_actions'][$hook][] = new ActionScheduler_Action($hook, [], $schedule, 'foehn');
}

beforeEach(function () {
    wp_stub_reset();
    loadActionSchedulerSchedules();
    $this->location = testDiscoveryLocation();
    $this->discovery = new CronDiscovery(
        $this->registry = new JobRegistry(),
        new JobRunner($this->registry, new GenericContainer()),
        $this->problems = new DiscoveryProblems(),
    );
});

describe('CronDiscovery', function () {
    it('discovers cron attributes on classes', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronFixture::class));

        $items = iterator_to_array($this->discovery->getItems());

        expect($items)->toHaveCount(1);
        expect($items[0]['className'])->toBe(CronFixture::class);
        expect($items[0]['attribute']->hook)->toBeNull();
        expect($items[0]['attribute']->intervalSeconds)->toBe(86400);
        expect($items[0]['attribute']->group)->toBe('foehn');
    });

    it('uses custom hook name when provided', function () {
        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(CronCustomHookFixture::class),
        );

        $items = iterator_to_array($this->discovery->getItems());

        expect($items)->toHaveCount(1);
        expect($items[0]['attribute']->hook)->toBe('my_plugin/sync_data');
        expect($items[0]['attribute']->intervalSeconds)->toBe(3600);
        expect($items[0]['attribute']->group)->toBe('my-plugin');
    });

    it('ignores classes without cron attributes', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(NoAttributeFixture::class));

        expect($this->discovery->getItems())->toHaveCount(0);
    });

    it('ignores classes without __invoke method', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(InvalidCronFixture::class));

        expect($this->discovery->getItems())->toHaveCount(0);
        expect($this->problems->all()[0]['reason'])->toContain('has #[AsCron] but no public __invoke() method');
        expect($this->problems->all()[0]['fix'])
            ->toBe('Add `public function __invoke(): void` to ' . InvalidCronFixture::class . '.');
    });

    it('reports hasItems correctly', function () {
        expect($this->discovery->getItems())->toHaveCount(0);

        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronFixture::class));

        expect($this->discovery->getItems())->not->toHaveCount(0);
    });

    it('registers action and schedules recurring action on apply', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronFixture::class));
        $this->discovery->apply();

        // Check add_action was called for the hook
        $actionCalls = wp_stub_get_calls('add_action');
        $cronActions = array_values(array_filter(
            $actionCalls,
            fn($call) => $call['args']['hook'] === 'foehn/tests/fixtures/cron_fixture',
        ));

        expect($cronActions)->toHaveCount(1);

        // Check as_schedule_recurring_action was called
        $scheduleCalls = wp_stub_get_calls('as_schedule_recurring_action');
        expect($scheduleCalls)->toHaveCount(1);
        expect($scheduleCalls[0]['args']['hook'])->toBe('foehn/tests/fixtures/cron_fixture');
        expect($scheduleCalls[0]['args']['intervalInSeconds'])->toBe(86400);
        expect($scheduleCalls[0]['args']['group'])->toBe('foehn');
    });

    it('does not schedule when the pending action has the same interval', function () {
        pendingCronAction(
            'foehn/tests/fixtures/cron_fixture',
            new ActionScheduler_IntervalSchedule(as_get_datetime_object(), 86400),
        );

        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronFixture::class));
        $this->discovery->apply();

        // add_action should still be called (callback registration)
        $actionCalls = wp_stub_get_calls('add_action');
        $cronActions = array_values(array_filter(
            $actionCalls,
            fn($call) => $call['args']['hook'] === 'foehn/tests/fixtures/cron_fixture',
        ));
        expect($cronActions)->toHaveCount(1);

        expect(wp_stub_get_calls('as_unschedule_all_actions'))->toBeEmpty();
        expect(wp_stub_get_calls('as_schedule_recurring_action'))->toBeEmpty();
    });

    it('looks for pending actions of the hook in its group', function () {
        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(CronCustomHookFixture::class),
        );
        $this->discovery->apply();

        expect(wp_stub_get_calls('as_get_scheduled_actions')[0]['args']['args'])->toBe([
            'hook' => 'my_plugin/sync_data',
            'group' => 'my-plugin',
            'status' => 'pending',
        ]);
    });

    it('does not schedule while an instance is running', function () {
        // A running instance has no pending action yet: it schedules the next one when it ends.
        $GLOBALS['wp_stub_as_has_scheduled'] = [
            'foehn/tests/fixtures/cron_fixture' => true,
        ];

        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronFixture::class));
        $this->discovery->apply();

        expect(wp_stub_get_calls('as_schedule_recurring_action'))->toBeEmpty();
    });

    it('reschedules when the interval changed', function () {
        pendingCronAction(
            'foehn/tests/fixtures/cron_fixture',
            new ActionScheduler_IntervalSchedule(as_get_datetime_object(), 3600),
        );

        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronFixture::class));
        $this->discovery->apply();

        $unscheduleCalls = wp_stub_get_calls('as_unschedule_all_actions');
        expect($unscheduleCalls)->toHaveCount(1);
        expect($unscheduleCalls[0]['args'])->toBe([
            'hook' => 'foehn/tests/fixtures/cron_fixture',
            'args' => [],
            'group' => 'foehn',
        ]);

        $scheduleCalls = wp_stub_get_calls('as_schedule_recurring_action');
        expect($scheduleCalls)->toHaveCount(1);
        expect($scheduleCalls[0]['args']['intervalInSeconds'])->toBe(86400);
    });

    it('reschedules an expression that became an interval', function () {
        pendingCronAction(
            'foehn/tests/fixtures/cron_fixture',
            new SiteTimezoneCronSchedule(as_get_datetime_object(), '0 0 * * *'),
        );

        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronFixture::class));
        $this->discovery->apply();

        expect(wp_stub_get_calls('as_unschedule_all_actions'))->toHaveCount(1);
        expect(wp_stub_get_calls('as_schedule_recurring_action'))->toHaveCount(1);
    });

    it('schedules a cron expression in the site timezone', function () {
        $GLOBALS['wp_stub_timezone'] = 'Europe/Paris';

        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(CronExpressionFixture::class),
        );
        $this->discovery->apply();

        expect(wp_stub_get_calls('as_schedule_recurring_action'))->toBeEmpty();

        $saveCalls = wp_stub_get_calls('ActionScheduler::store()->save_action');
        expect($saveCalls)->toHaveCount(1);

        /** @var ActionScheduler_Action $action */
        $action = $saveCalls[0]['args']['action'];
        expect($action->get_hook())->toBe('foehn/tests/fixtures/cron_expression_fixture');
        expect($action->get_args())->toBe([]);
        expect($action->get_group())->toBe('foehn');

        $schedule = $action->get_schedule();
        expect($schedule)->toBeInstanceOf(SiteTimezoneCronSchedule::class);
        expect($schedule->get_recurrence())->toBe('0 0 * * *');

        // The first run is the next midnight in Paris.
        $expected = new DateTimeImmutable('tomorrow', new DateTimeZone('Europe/Paris'));
        expect($schedule->get_date()->getTimestamp())->toBe($expected->getTimestamp());
    });

    it('does not schedule when the pending action has the same expression', function () {
        pendingCronAction(
            'foehn/tests/fixtures/cron_expression_fixture',
            new SiteTimezoneCronSchedule(as_get_datetime_object(), '0 0 * * *'),
        );

        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(CronExpressionFixture::class),
        );
        $this->discovery->apply();

        expect(wp_stub_get_calls('as_unschedule_all_actions'))->toBeEmpty();
        expect(wp_stub_get_calls('ActionScheduler::store()->save_action'))->toBeEmpty();
    });

    it('reschedules when the expression changed', function () {
        pendingCronAction(
            'foehn/tests/fixtures/cron_expression_fixture',
            new SiteTimezoneCronSchedule(as_get_datetime_object(), '0 3 * * *'),
        );

        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(CronExpressionFixture::class),
        );
        $this->discovery->apply();

        expect(wp_stub_get_calls('as_unschedule_all_actions'))->toHaveCount(1);

        $saveCalls = wp_stub_get_calls('ActionScheduler::store()->save_action');
        expect($saveCalls)->toHaveCount(1);
        expect($saveCalls[0]['args']['action']->get_schedule()->get_recurrence())->toBe('0 0 * * *');
    });

    it('reschedules an interval that became an expression', function () {
        pendingCronAction(
            'foehn/tests/fixtures/cron_expression_fixture',
            new ActionScheduler_IntervalSchedule(as_get_datetime_object(), 86400),
        );

        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(CronExpressionFixture::class),
        );
        $this->discovery->apply();

        expect(wp_stub_get_calls('as_unschedule_all_actions'))->toHaveCount(1);
        expect(wp_stub_get_calls('ActionScheduler::store()->save_action'))->toHaveCount(1);
    });

    it('reschedules an expression that Action Scheduler would read in UTC', function () {
        // Same expression, but in a plain ActionScheduler_CronSchedule.
        pendingCronAction(
            'foehn/tests/fixtures/cron_expression_fixture',
            new ActionScheduler_CronSchedule(as_get_datetime_object(), '0 0 * * *'),
        );

        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(CronExpressionFixture::class),
        );
        $this->discovery->apply();

        expect(wp_stub_get_calls('as_unschedule_all_actions'))->toHaveCount(1);
        expect(wp_stub_get_calls('ActionScheduler::store()->save_action'))->toHaveCount(1);
    });

    it('reports an invalid cron expression and skips the class', function () {
        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(InvalidCronExpressionFixture::class),
        );

        expect($this->discovery->getItems())->toHaveCount(0);
        expect($this->problems->all()[0]['attribute'])->toBe('#[AsCron]');
        expect($this->problems->all()[0]['reason'])
            ->toBe(
                InvalidCronExpressionFixture::class
                . ' has #[AsCron] with an invalid schedule, so the event is not scheduled.'
                . ' "0 0 * *" is not a valid cron expression: it must have 5 fields'
                . ' (minute, hour, day of month, month, day of week), it has 4.',
            );
        expect($this->problems->all()[0]['fix'])->toContain('`0 0 * * *`');
    });

    it('keeps no monitor when the attribute asks for none', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronFixture::class));

        expect(iterator_to_array($this->discovery->getItems())[0]['monitor'])->toBeNull();
    });

    it('takes the monitor slug from the hook name with monitor: true', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronMonitorFixture::class));

        expect(iterator_to_array($this->discovery->getItems())[0]['monitor'])
            ->toBe('foehn-tests-fixtures-cron_monitor_fixture');
        expect($this->problems->all())->toBe([]);
    });

    it('keeps the monitor slug that the attribute gives', function () {
        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(CronMonitorSlugFixture::class),
        );

        expect(iterator_to_array($this->discovery->getItems())[0]['monitor'])->toBe('nightly-import');
    });

    it('cuts the slug of a long custom hook to 50 characters', function () {
        $cron = new
            #[AsCron(3600, hook: 'my_plugin/Import Every Product Of The Catalogue From The ERP', monitor: true)]
            class {
                public function __invoke(): void {}
            };

        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector($cron::class));

        expect(iterator_to_array($this->discovery->getItems())[0]['monitor'])
            ->toBe('my_plugin-import-every-product-of-the-catalogue-fr');
    });

    it('reports a monitor with an interval below one minute, and keeps the cron with no monitor', function () {
        $cron = new
            #[AsCron(30, hook: 'my_plugin/poll', monitor: true)]
            class {
                public function __invoke(): void {}
            };

        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector($cron::class));

        expect($this->discovery->getItems())->toHaveCount(1);
        expect(iterator_to_array($this->discovery->getItems())[0]['monitor'])->toBeNull();
        expect($this->problems->all()[0]['attribute'])->toBe('#[AsCron]');
        expect($this->problems->all()[0]['reason'])
            ->toBe(
                $cron::class
                . ' has #[AsCron] with monitor and an interval of 30 seconds, so Sentry does not monitor it:'
                . ' a Sentry cron monitor needs one minute or more.',
            );
        expect($this->problems->all()[0]['fix'])->toBe('Use an interval of 60 seconds or more, or remove `monitor`.');
    });

    it('reports a monitor slug that Sentry does not accept, and keeps the cron with no monitor', function () {
        $cron = new
            #[AsCron(3600, hook: 'my_plugin/sync', monitor: 'Nightly Sync')]
            class {
                public function __invoke(): void {}
            };

        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector($cron::class));

        expect(iterator_to_array($this->discovery->getItems())[0]['monitor'])->toBeNull();
        expect($this->problems->all()[0]['reason'])->toContain('with the monitor slug "Nightly Sync"');
    });

    it('reports a hook that gives no monitor slug, and keeps the cron with no monitor', function () {
        $cron = new
            #[AsCron(3600, hook: '!!!', monitor: true)]
            class {
                public function __invoke(): void {}
            };

        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector($cron::class));

        expect($this->discovery->getItems())->toHaveCount(1);
        expect(iterator_to_array($this->discovery->getItems())[0]['monitor'])->toBeNull();
        expect($this->problems->all()[0]['reason'])
            ->toBe(
                $cron::class
                . ' has #[AsCron] with monitor: true and the hook "!!!", so Sentry does not monitor it:'
                . ' the hook has no letter or digit to make a slug from.',
            );
    });

    it('does nothing on apply when no items discovered', function () {
        $this->discovery->apply();

        expect(wp_stub_get_calls('add_action'))->toBeEmpty();
        expect(wp_stub_get_calls('as_schedule_recurring_action'))->toBeEmpty();
    });

    it('does nothing when Action Scheduler is not available', function () {
        // Create a subclass that reports AS as unavailable
        $unavailableDiscovery = new class(
            new JobRegistry(),
            new JobRunner(new JobRegistry(), new GenericContainer()),
            new DiscoveryProblems(),
        ) extends CronDiscovery {
            protected function isActionSchedulerAvailable(): bool
            {
                return false;
            }
        };

        $unavailableDiscovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronFixture::class));
        $unavailableDiscovery->apply();

        // No actions should have been registered
        expect(wp_stub_get_calls('add_action'))->toBeEmpty();
        expect(wp_stub_get_calls('as_schedule_recurring_action'))->toBeEmpty();
    });

    it('supports caching', function () {
        $this->discovery->discover($this->location, new \Tempest\Reflection\ClassReflector(CronFixture::class));
        $this->discovery->discover(
            $this->location,
            new \Tempest\Reflection\ClassReflector(CronMonitorSlugFixture::class),
        );

        expect($this->discovery->getItems()->getForLocation($this->location))->not->toBeEmpty();

        $restored = restoreThroughCacheFile(
            $this->discovery,
            new CronDiscovery(
                new JobRegistry(),
                new JobRunner(new JobRegistry(), new GenericContainer()),
                new DiscoveryProblems(),
            ),
            $this->location,
        );

        expect(iterator_to_array($restored->getItems()))->toEqual(iterator_to_array($this->discovery->getItems()));
    });
});
