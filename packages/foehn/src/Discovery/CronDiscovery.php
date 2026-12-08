<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Discovery;

use ActionScheduler_Action;
use ActionScheduler_IntervalSchedule;
use ActionScheduler_Schedule;
use InvalidArgumentException;
use Studiometa\Foehn\Attributes\AsCron;
use Studiometa\Foehn\Attributes\AsDiscovery;
use Studiometa\Foehn\Discovery\Concerns\IsWpDiscovery;
use Studiometa\Foehn\Jobs\CronMonitor;
use Studiometa\Foehn\Jobs\HookNameResolver;
use Studiometa\Foehn\Jobs\JobRegistry;
use Studiometa\Foehn\Jobs\JobRunner;
use Studiometa\Foehn\Jobs\SiteTimezoneCronSchedule;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;

/**
 * Discovers classes marked with #[AsCron] attribute
 * and registers them as recurring Action Scheduler actions.
 */
#[AsDiscovery(phase: DiscoveryPhase::Main)]
class CronDiscovery implements Discovery
{
    use IsWpDiscovery;

    public function __construct(
        private readonly JobRegistry $jobRegistry,
        private readonly JobRunner $runner,
        private readonly DiscoveryProblems $problems,
    ) {}

    /**
     * Discover cron attributes on classes.
     *
     * @param DiscoveryLocation $location
     * @param ClassReflector $class
     */
    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        if (!$this->isConcrete($class)) {
            return;
        }

        try {
            $attribute = $class->getAttribute(AsCron::class);
        } catch (InvalidArgumentException $e) {
            $this->problems->report(
                $location,
                $class->getName(),
                '#[AsCron]',
                sprintf(
                    '%s has #[AsCron] with an invalid schedule, so the event is not scheduled. %s',
                    $class->getName(),
                    $e->getMessage(),
                ),
                'Write the expression as five fields: minute, hour, day of month, month and day of week, for example `0 0 * * *`.',
            );

            return;
        }

        if ($attribute === null) {
            return;
        }

        if (
            !$class->getReflection()->hasMethod('__invoke')
            || !$class->getReflection()->getMethod('__invoke')->isPublic()
        ) {
            $this->problems->report(
                $location,
                $class->getName(),
                '#[AsCron]',
                sprintf(
                    '%s has #[AsCron] but no public __invoke() method, so the event is not scheduled.',
                    $class->getName(),
                ),
                sprintf('Add `public function __invoke(): void` to %s.', $class->getName()),
            );

            return;
        }

        $this->addItem($location, [
            'attribute' => $attribute,
            'className' => $class->getName(),
            'monitor' => $this->monitorSlug($location, $class->getName(), $attribute),
        ]);
    }

    /**
     * The slug of the Sentry cron monitor that the attribute asks for, or null.
     *
     * A monitor that Sentry cannot accept is a discovery problem: the cron still runs,
     * with no monitor.
     *
     * @param class-string $className
     */
    private function monitorSlug(DiscoveryLocation $location, string $className, AsCron $attribute): ?string
    {
        if ($attribute->monitor === false) {
            return null;
        }

        if ($attribute->intervalSeconds !== null && $attribute->intervalSeconds < CronMonitor::MIN_INTERVAL) {
            $this->problems->report(
                $location,
                $className,
                '#[AsCron]',
                sprintf(
                    '%s has #[AsCron] with monitor and an interval of %d seconds, so Sentry does not monitor it: a Sentry cron monitor needs one minute or more.',
                    $className,
                    $attribute->intervalSeconds,
                ),
                'Use an interval of 60 seconds or more, or remove `monitor`.',
            );

            return null;
        }

        if ($attribute->monitor === true) {
            $hook = HookNameResolver::forCron($className, $attribute->hook);
            $slug = CronMonitor::slugFromHook($hook);

            if (CronMonitor::isValidSlug($slug)) {
                return $slug;
            }

            $this->problems->report(
                $location,
                $className,
                '#[AsCron]',
                sprintf(
                    '%s has #[AsCron] with monitor: true and the hook "%s", so Sentry does not monitor it: the hook has no letter or digit to make a slug from.',
                    $className,
                    $hook,
                ),
                'Give the slug, for example `monitor: \'nightly-import\'`, or a hook name with letters or digits.',
            );

            return null;
        }

        if (!CronMonitor::isValidSlug($attribute->monitor)) {
            $this->problems->report(
                $location,
                $className,
                '#[AsCron]',
                sprintf(
                    '%s has #[AsCron] with the monitor slug "%s", so Sentry does not monitor it: a slug has 1 to 50 lowercase letters, digits, `_` or `-`.',
                    $className,
                    $attribute->monitor,
                ),
                'Write the slug in lowercase letters, digits, `_` and `-`, or use `monitor: true` for a slug from the hook name.',
            );

            return null;
        }

        return $attribute->monitor;
    }

    /**
     * Apply discovered cron jobs by registering them with Action Scheduler.
     */
    public function apply(): void
    {
        // Action Scheduler must be available
        if (!$this->isActionSchedulerAvailable()) {
            return;
        }

        foreach ($this->getItems() as $item) {
            $this->registerCron($item);
        }
    }

    /**
     * Check if Action Scheduler functions are available.
     */
    protected function isActionSchedulerAvailable(): bool
    {
        return (
            function_exists('as_schedule_recurring_action')
            && function_exists('as_get_scheduled_actions')
            && function_exists('as_has_scheduled_action')
        );
    }

    /**
     * Register a single cron job.
     *
     * @param array<string, mixed> $item
     */
    private function registerCron(array $item): void
    {
        /** @var AsCron $attribute */
        $attribute = $item['attribute'];
        /** @var class-string $className */
        $className = $item['className'];

        /** @var string|null $slug */
        $slug = $item['monitor'] ?? null;

        $hook = HookNameResolver::forCron($className, $attribute->hook);
        $group = $attribute->group;
        $monitor = $slug === null ? null : new CronMonitor($slug, $attribute->intervalSeconds, $attribute->expression);

        // The runner finds the classes and their monitors from the hook that runs.
        $this->jobRegistry->registerCron($hook, $className, $group, $monitor);
        add_action($hook, [$this->runner, 'runCron']);
        $this->runner->listen();

        // Before the data store is ready, the queries below answer "nothing scheduled"
        // while a save to the store still works: each request would add an action.
        if (!\ActionScheduler::is_initialized()) {
            return;
        }

        /** @var array<int, ActionScheduler_Action> $pending */
        $pending = \as_get_scheduled_actions(['hook' => $hook, 'group' => $group, 'status' => 'pending']);

        if ($pending === []) {
            // A running instance schedules its own next run when it ends.
            if (!\as_has_scheduled_action($hook, [], $group)) {
                $this->schedule($attribute, $hook, $group);
            }

            return;
        }

        foreach ($pending as $action) {
            if ($this->matches($action->get_schedule(), $attribute)) {
                continue;
            }

            // The interval or the expression changed since the action was scheduled.
            \as_unschedule_all_actions($hook, [], $group);
            $this->schedule($attribute, $hook, $group);

            return;
        }
    }

    /**
     * Whether a scheduled action already recurs the way the attribute asks.
     */
    private function matches(ActionScheduler_Schedule $schedule, AsCron $attribute): bool
    {
        if ($attribute->expression !== null) {
            return (
                $schedule instanceof SiteTimezoneCronSchedule
                && $schedule->get_recurrence() === $attribute->expression
            );
        }

        return (
            $schedule instanceof ActionScheduler_IntervalSchedule
            && (int) $schedule->get_recurrence() === $attribute->intervalSeconds
        );
    }

    /**
     * Schedule the first run.
     *
     * An expression gets a SiteTimezoneCronSchedule, saved to the store directly:
     * `as_schedule_cron_action()` would build an ActionScheduler_CronSchedule, which
     * reads the expression in UTC.
     */
    private function schedule(AsCron $attribute, string $hook, string $group): void
    {
        if ($attribute->expression === null) {
            \as_schedule_recurring_action(time(), (int) $attribute->intervalSeconds, $hook, [], $group);

            return;
        }

        $schedule = new SiteTimezoneCronSchedule(\as_get_datetime_object(), $attribute->expression);

        \ActionScheduler::store()->save_action(new ActionScheduler_Action($hook, [], $schedule, $group));
    }
}
