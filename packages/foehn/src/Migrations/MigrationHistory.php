<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Migrations;

use RuntimeException;
use Studiometa\Foehn\Contracts\MigratesUp;

/**
 * The migrations that ran on this site, in the `foehn_migrations` option.
 *
 * The option holds the name of each migration and the time it ran, as an ISO 8601
 * date in UTC. It is not autoloaded: only `wp foehn migrate`, `migrate:status`,
 * `verify` and `inspect` read it.
 */
final readonly class MigrationHistory
{
    public const string OPTION = 'foehn_migrations';

    /**
     * The name of each migration that ran, and when.
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        $value = get_option(self::OPTION, []);

        if (!is_array($value)) {
            return [];
        }

        $history = [];

        foreach ($value as $name => $ranAt) {
            if (!is_string($ranAt)) {
                continue;
            }

            $history[(string) $name] = $ranAt;
        }

        return $history;
    }

    /**
     * The migrations of this list that have not run, in the order of the list.
     *
     * @param list<MigratesUp> $migrations
     * @return list<MigratesUp>
     */
    public function pending(array $migrations): array
    {
        $ran = $this->all();

        return array_values(array_filter(
            $migrations,
            static fn(MigratesUp $migration): bool => !array_key_exists($migration->name, $ran),
        ));
    }

    /**
     * Record that a migration ran at this time.
     *
     * The value always changes, because it adds a name. So `false` from `update_option()`
     * means that the database write failed.
     *
     * @throws RuntimeException When the history could not be written
     */
    public function record(string $name, int $time): void
    {
        if (!update_option(self::OPTION, [...$this->all(), $name => gmdate(DATE_ATOM, $time)], false)) {
            throw new RuntimeException(sprintf('The %s option could not be written.', self::OPTION));
        }
    }
}
