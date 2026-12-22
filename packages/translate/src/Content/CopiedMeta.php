<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Content;

use ReflectionMethod;

/**
 * The meta keys that Polylang copies from a post to its translation.
 */
final class CopiedMeta
{
    /**
     * The keys as Polylang builds them: the public meta of the two posts, the page template, the featured image and
     * the media meta, then the `pll_copy_post_metas` filter. With no Polylang object, only the filter gives keys.
     *
     * @return array<array-key, mixed>
     */
    public static function keys(int $from, int $to, string $code): array
    {
        $polylang = function_exists('PLL') ? PLL() : null;
        $sync = is_object($polylang) ? $polylang->sync->post_metas ?? null : null;

        if (is_object($sync) && method_exists($sync, 'get_metas_to_copy')) {
            $keys = new ReflectionMethod($sync, 'get_metas_to_copy')->invoke($sync, $from, $to, $code, false);

            return is_array($keys) ? $keys : [];
        }

        $keys = apply_filters('pll_copy_post_metas', [], false, $from, $to, $code);

        return is_array($keys) ? $keys : [];
    }
}
