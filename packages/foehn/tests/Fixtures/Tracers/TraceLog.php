<?php

declare(strict_types=1);

namespace Tests\Fixtures\Tracers;

/**
 * What the fixture tracers did, in order, and how the first one misbehaves. Not a
 * reporter, so discovery skips it.
 */
final class TraceLog
{
    /** @var list<string> */
    public static array $events = [];

    /**
     * How AlphaTracer misbehaves: null (it does not), `before` (it throws before the
     * work), `after` (it throws after the work), `skip` (it never calls the work) or
     * `swallow` (it drops the exception of the work).
     */
    public static ?string $failure = null;

    public static function reset(): void
    {
        self::$events = [];
        self::$failure = null;
    }
}
