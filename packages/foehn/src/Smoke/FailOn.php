<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Smoke;

/**
 * The level from which a recorded error makes `wp foehn smoke` fail: `--fail-on`.
 *
 * The levels, from the lowest: `deprecated`, `notice`, `warning`, then `exception` and
 * `fatal`, which have the same rank. The default is `warning`: a deprecation and a
 * notice are reported, not failed.
 */
final readonly class FailOn
{
    public const string DEFAULT = 'warning';

    /** @var array<string, int> */
    private const array RANKS = [
        'deprecated' => 0,
        'notice' => 1,
        'warning' => 2,
        'exception' => 3,
        'fatal' => 3,
    ];

    private function __construct(
        public string $level,
    ) {}

    /**
     * The threshold of a level, or null when the level is not known.
     */
    public static function fromLevel(string $level): ?self
    {
        return array_key_exists($level, self::RANKS) ? new self($level) : null;
    }

    /**
     * @return list<string>
     */
    public static function levels(): array
    {
        return array_keys(self::RANKS);
    }

    /**
     * Whether an error of this level makes the command fail. A level that is not known
     * fails, so an error is never left out.
     */
    public function fails(string $level): bool
    {
        return (self::RANKS[$level] ?? PHP_INT_MAX) >= self::RANKS[$this->level];
    }
}
