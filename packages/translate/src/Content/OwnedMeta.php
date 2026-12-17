<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

/**
 * The meta that a translation owns, put aside while Polylang copies the meta of the source over the translation.
 */
final readonly class OwnedMeta
{
    /**
     * @param 'post'|'term' $type The kind of object that has the meta.
     */
    public function __construct(
        private string $type = 'post',
    ) {}

    /**
     * The raw value of some keys, and null for a key that has none. A key that holds the structure of a repeater or
     * of a flexible content has its rows too (`<key>_<row>_<name>`): the object has them now, and they are kept.
     *
     * @param list<string> $keys
     *
     * @return array<string, mixed>
     */
    public function snapshot(int $id, array $keys): array
    {
        $snapshot = [];

        foreach ([...$keys, ...$this->rows($id, $keys)] as $key) {
            $value = $this->type === 'term' ? get_term_meta($id, $key, true) : get_post_meta($id, $key, true);
            $snapshot[$key] = $value === '' || $value === [] ? null : $value;
        }

        return $snapshot;
    }

    /**
     * Put the values of {@see self::snapshot()} back, and delete the keys that had none. The rows that Polylang
     * added to a structure (the keys of $owned) are deleted: the structure is the one that was put aside.
     *
     * @param array<string, mixed> $snapshot
     * @param list<string> $owned The keys that were given to {@see self::snapshot()}.
     */
    public function restore(int $id, array $snapshot, array $owned = []): void
    {
        foreach (array_diff($this->rows($id, $owned), array_keys($snapshot)) as $key) {
            $this->delete($id, $key);
        }

        foreach ($snapshot as $key => $value) {
            if ($value === null) {
                $this->delete($id, $key);

                continue;
            }

            $this->type === 'term'
                ? update_term_meta($id, $key, wp_slash($value))
                : update_post_meta($id, $key, wp_slash($value));
        }
    }

    /**
     * The keys of the rows of some structures that the object has: `<key>_<row>_<name>`.
     *
     * @param list<string> $keys
     *
     * @return list<string>
     */
    private function rows(int $id, array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $all = $this->type === 'term' ? get_term_meta($id) : get_post_meta($id);
        $pattern =
            '/^(?:'
            . implode('|', array_map(static fn(string $key): string => preg_quote($key, '/'), $keys))
            . ')_\d+_/';

        $rows = [];

        foreach (array_keys(is_array($all) ? $all : []) as $key) {
            if (preg_match($pattern, (string) $key) !== 1) {
                continue;
            }

            $rows[] = (string) $key;
        }

        return $rows;
    }

    private function delete(int $id, string $key): void
    {
        if ($this->type === 'term') {
            // @mago-expect analysis:possibly-invalid-argument
            delete_term_meta($id, $key);

            return;
        }

        // @mago-expect analysis:possibly-invalid-argument
        delete_post_meta($id, $key);
    }
}
