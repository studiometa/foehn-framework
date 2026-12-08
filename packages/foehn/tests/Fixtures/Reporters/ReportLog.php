<?php

declare(strict_types=1);

namespace Tests\Fixtures\Reporters;

/**
 * What the fixture reporters got, in order. Not a reporter, so discovery skips it.
 */
final class ReportLog
{
    /** @var list<array{reporter: class-string, message: string, context: array<string, scalar|null>}> */
    public static array $reports = [];

    /**
     * @param array<string, scalar|null> $context
     */
    public static function add(string $reporter, string $message, array $context): void
    {
        self::$reports[] = ['reporter' => $reporter, 'message' => $message, 'context' => $context];
    }
}
