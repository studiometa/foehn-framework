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
     * The raw value of some keys, and null for a key that has none.
     *
     * @param list<string> $keys
     *
     * @return array<string, mixed>
     */
    public function snapshot(int $id, array $keys): array
    {
        $snapshot = [];

        foreach ($keys as $key) {
            $value = $this->type === 'term' ? get_term_meta($id, $key, true) : get_post_meta($id, $key, true);
            $snapshot[$key] = $value === '' || $value === [] ? null : $value;
        }

        return $snapshot;
    }

    /**
     * Put the values of {@see self::snapshot()} back, and delete the keys that had none.
     *
     * @param array<string, mixed> $snapshot
     */
    public function restore(int $id, array $snapshot): void
    {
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
