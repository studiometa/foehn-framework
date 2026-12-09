<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Errors;

/**
 * The cap on how often one error is written to the log: `PER_MINUTE` entries per
 * fingerprint in one minute, for all the requests together.
 *
 * A warning in a partial of each page would otherwise write one entry per request, and
 * a busy site would fill the log in a few minutes. The counts of the current minute are
 * kept in one small JSON file beside the log, read and written under a lock. A file
 * that cannot be opened lets each entry through: the log write after it fails too.
 */
final readonly class RateLimit
{
    public const int PER_MINUTE = 10;

    public function __construct(
        private string $file,
        private int $limit = self::PER_MINUTE,
    ) {}

    /**
     * The limit of an error log, in a file beside it.
     */
    public static function forLog(ErrorLog $log): self
    {
        return new self(rtrim($log->directory(), '/') . '/errors-rate.json');
    }

    /**
     * Count one more entry for a fingerprint. False when the fingerprint has reached
     * the limit in the current minute: do not write the entry.
     *
     * @param int|null $now A Unix time, for the tests
     */
    public function allow(string $fingerprint, ?int $now = null): bool
    {
        $directory = dirname($this->file);

        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            return true;
        }

        $handle = fopen($this->file, 'c+');

        if ($handle === false) {
            return true;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return true;
            }

            $minute = intdiv($now ?? time(), 60);
            $state = json_decode((string) stream_get_contents($handle), true);
            /** @var array<string, int> $counts */
            $counts = is_array($state) && ($state['minute'] ?? null) === $minute && is_array($state['counts'] ?? null)
                ? array_filter($state['counts'], is_int(...))
                : [];
            $count = $counts[$fingerprint] ?? 0;

            if ($count >= $this->limit) {
                return false;
            }

            $counts[$fingerprint] = $count + 1;

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode(['minute' => $minute, 'counts' => $counts]));
            fflush($handle);

            return true;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
