<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Attributes;

use Attribute;
use InvalidArgumentException;
use Studiometa\Foehn\Jobs\CronInterval;

/**
 * Mark a class as a recurring cron job handler.
 *
 * The class must implement `__invoke()` with no required arguments.
 * The job is auto-scheduled by discovery using Action Scheduler.
 *
 * Usage:
 *
 *     #[AsCron(CronInterval::Daily)]
 *     final class CleanupLogs
 *     {
 *         public function __invoke(): void { ... }
 *     }
 *
 *     #[AsCron(CronInterval::Hourly, group: 'my-plugin')]
 *     final class SyncInventory
 *     {
 *         public function __invoke(): void { ... }
 *     }
 *
 *     // Custom interval in seconds
 *     #[AsCron(300)]
 *     final class PollExternalApi
 *     {
 *         public function __invoke(): void { ... }
 *     }
 *
 *     // Cron expression, read in the site timezone: every day at midnight
 *     #[AsCron('0 0 * * *')]
 *     final class PurgeAgenda
 *     {
 *         public function __invoke(): void { ... }
 *     }
 *
 *     // A Sentry cron monitor, with a slug from the hook name
 *     #[AsCron(CronInterval::Daily, monitor: true)]
 *     final class ImportProducts
 *     {
 *         public function __invoke(): void { ... }
 *     }
 *
 * Available schedules: CronInterval::Hourly, CronInterval::TwiceDaily,
 * CronInterval::Daily, CronInterval::Weekly, any integer (seconds), or a cron
 * expression with five fields (minute, hour, day of month, month, day of week).
 *
 * `monitor` asks the Sentry adapter for a cron monitor: a check-in when each run starts
 * and ends. `true` takes the slug from the hook name, a string is the slug. Each
 * monitor uses Sentry quota, so it is per class: nothing monitors every cron.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsCron
{
    /**
     * The allowed values of each field of a cron expression, in order.
     *
     * @var list<array{string, int, int}>
     */
    private const array FIELDS = [
        ['minute',       0, 59],
        ['hour',         0, 23],
        ['day of month', 1, 31],
        ['month',        1, 12],
        ['day of week',  0, 7],
    ];

    /**
     * The most days each month can have, February in a leap year included.
     *
     * @var array<int, int>
     */
    private const array DAYS_IN_MONTH = [
        1 => 31,
        2 => 29,
        3 => 31,
        4 => 30,
        5 => 31,
        6 => 30,
        7 => 31,
        8 => 31,
        9 => 30,
        10 => 31,
        11 => 30,
        12 => 31,
    ];

    /**
     * The recurrence interval in seconds, or null when the schedule is a cron expression.
     */
    public ?int $intervalSeconds;

    /**
     * The cron expression with single spaces, or null when the schedule is an interval.
     */
    public ?string $expression;

    /**
     * @param CronInterval|int|string $schedule Recurrence interval (enum or custom seconds) or cron expression
     * @param string $group Action Scheduler group for admin UI filtering
     * @param string|null $hook Custom hook name (defaults to class-derived name)
     * @param bool|string $monitor A Sentry cron monitor: `true` for a slug from the hook name, or the slug
     *
     * @throws InvalidArgumentException When $schedule is not a valid cron expression
     */
    public function __construct(
        public CronInterval|int|string $schedule,
        public string $group = 'foehn',
        public ?string $hook = null,
        public bool|string $monitor = false,
    ) {
        if (is_string($schedule)) {
            $this->intervalSeconds = null;
            $this->expression = self::normalizeExpression($schedule);

            return;
        }

        $this->intervalSeconds = $schedule instanceof CronInterval ? $schedule->value : $schedule;
        $this->expression = null;
    }

    /**
     * Validate a cron expression and join its fields with single spaces.
     *
     * Each field is a list of `*`, a number or a range of numbers, each with an
     * optional `/step`. Names (`MON`, `JAN`), macros (`@daily`) and the `L`, `W`
     * and `#` modifiers are not accepted.
     *
     * The result is the form Action Scheduler gives back for a stored cron schedule,
     * so discovery can compare the two.
     *
     * @throws InvalidArgumentException
     */
    private static function normalizeExpression(string $expression): string
    {
        $fields = preg_split('/\s+/', trim($expression), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($fields) !== count(self::FIELDS)) {
            throw new InvalidArgumentException(sprintf(
                '"%s" is not a valid cron expression: it must have 5 fields (minute, hour, day of month, month, day of week), it has %d.',
                $expression,
                count($fields),
            ));
        }

        foreach ($fields as $index => $field) {
            [$name, $min, $max] = self::FIELDS[$index];

            foreach (explode(',', $field) as $item) {
                if (!self::isValidItem($item, $min, $max)) {
                    throw new InvalidArgumentException(sprintf(
                        '"%s" is not a valid cron expression: "%s" is not a valid %s. Use *, a number from %d to %d, a range such as %d-%d, and an optional /step.',
                        $expression,
                        $field,
                        $name,
                        $min,
                        $max,
                        $min,
                        $max,
                    ));
                }
            }
        }

        // Action Scheduler throws on each request for a date that never comes, such as 31 February.
        if (!self::hasDate($fields[2], $fields[3])) {
            throw new InvalidArgumentException(sprintf(
                '"%s" is not a valid cron expression: no month in "%s" has a day in "%s".',
                $expression,
                $fields[3],
                $fields[2],
            ));
        }

        return implode(' ', $fields);
    }

    /**
     * Whether one of the days of the month falls in one of the months.
     */
    private static function hasDate(string $dayOfMonth, string $month): bool
    {
        $days = self::values($dayOfMonth, 1, 31);

        if ($days === []) {
            return false;
        }

        foreach (self::values($month, 1, 12) as $value) {
            if (min($days) <= self::DAYS_IN_MONTH[$value]) {
                return true;
            }
        }

        return false;
    }

    /**
     * The values a valid field matches, as the cron library of Action Scheduler reads it.
     *
     * That library reads a step on `*` as "every value that the step divides", not "every
     * step values from the first one": a step of 40 on `*` in the day of month matches no day.
     *
     * @return list<int>
     */
    private static function values(string $field, int $min, int $max): array
    {
        $values = [];

        foreach (explode(',', $field) as $item) {
            $parts = explode('/', $item, 2);
            $range = $parts[0];
            $step = $parts[1] ?? null;

            if ($range === '*') {
                foreach (range($min, $max) as $value) {
                    if (!($step === null || ($value % (int) $step) === 0)) {
                        continue;
                    }

                    $values[] = $value;
                }

                continue;
            }

            [$from, $to] = array_pad(explode('-', $range, 2), 2, $step === null ? $range : (string) $max);

            for ($value = (int) $from; $value <= (int) $to; $value += (int) ($step ?? 1)) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /**
     * Whether one item of a field list is `*`, `n` or `n-m`, with an optional `/step`.
     */
    private static function isValidItem(string $item, int $min, int $max): bool
    {
        $matches = [];

        if (preg_match('/^(?:(\*)|(\d+)(?:-(\d+))?)(?:\/(\d+))?$/', $item, $matches, PREG_UNMATCHED_AS_NULL) !== 1) {
            return false;
        }

        [, $any, $from, $to, $step] = $matches + [null, null, null, null, null];

        if ($step !== null && (int) $step === 0) {
            return false;
        }

        if ($any !== null) {
            return true;
        }

        $from = (int) $from;
        $to = $to !== null ? (int) $to : $from;

        return $from >= $min && $to <= $max && $from <= $to;
    }
}
