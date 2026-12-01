<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Verification\Production;

use Studiometa\Foehn\Verification\VerificationResult;

/**
 * Every migration of the release has run on this site.
 *
 * A pending migration means the release step did not run `wp foehn migrate --force`, or
 * it failed: the new code then runs on data it was not written for. A project with no
 * migration passes.
 */
final readonly class MigrationsCheck implements Check
{
    public const string NAME = 'migrations-pending';

    /**
     * @param list<string> $pending The names of the migrations that have not run, in run order
     * @param int $total The number of migrations of the project
     */
    public function __construct(
        private array $pending,
        private int $total,
    ) {}

    public function run(): array
    {
        $details = ['migrations' => $this->total, 'pending' => $this->pending];

        if ($this->pending !== []) {
            return [VerificationResult::fail(
                self::NAME,
                sprintf(
                    '%d migration%s not run. Run `wp foehn migrate --force` in the release step.',
                    count($this->pending),
                    count($this->pending) === 1 ? ' has' : 's have',
                ),
                $details,
            )];
        }

        return [VerificationResult::pass(
            self::NAME,
            $this->total === 0 ? 'The project has no migration.' : 'Every migration has run.',
            $details,
        )];
    }
}
