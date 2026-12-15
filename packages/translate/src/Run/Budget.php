<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Run;

/**
 * The time that a run may still use.
 *
 * A command or a job checks it between two calls of the engine, and stops cleanly when it is spent. The
 * work that is done stays in the translation memory, so the next run goes on from there.
 */
final readonly class Budget
{
    /**
     * @param int|null $deadline The `hrtime()` value, in nanoseconds, after which the budget is spent. Null is no limit.
     */
    private function __construct(
        private ?int $deadline,
    ) {}

    /**
     * A budget of some seconds from now. 0 or less is no limit.
     */
    public static function seconds(int $seconds): self
    {
        return $seconds > 0 ? new self((int) hrtime(true) + ($seconds * 1_000_000_000)) : new self(null);
    }

    public static function unlimited(): self
    {
        return new self(null);
    }

    /**
     * A budget that is already spent.
     */
    public static function spent(): self
    {
        return new self(0);
    }

    public function expired(): bool
    {
        return $this->deadline !== null && hrtime(true) > $this->deadline;
    }

    /**
     * The seconds that are left, rounded up and at least 1, or 0 for no limit.
     */
    public function remaining(): int
    {
        if ($this->deadline === null) {
            return 0;
        }

        return max(1, (int) ceil(($this->deadline - hrtime(true)) / 1_000_000_000));
    }
}
