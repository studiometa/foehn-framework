<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Integrations\Polylang;

use ReflectionClass;

/**
 * Keeps `home_url()` in the language of the page for the theme of a Føhn project.
 *
 * Polylang adds the language to the home URL only for a call that comes from a file it
 * knows: a file under the theme root, and a few WordPress functions. It reads the call
 * stack, which holds resolved paths. A Føhn theme is often a symbolic link from the
 * theme root to a directory of the project, and Timber is a Composer package outside the
 * theme: the logo, the search form and each `home_url()` of the theme then go to the
 * default language.
 */
final readonly class HomeUrl
{
    public function register(): void
    {
        // Polylang applies this filter only when it runs: there is nothing to check.
        add_filter('pll_home_url_white_list', $this->allow(...));
    }

    /**
     * Add the real directories of the theme and of Timber to the list of Polylang.
     *
     * @param mixed $list Entries with a `file` or a `function` key.
     * @return mixed
     */
    public function allow(mixed $list): mixed
    {
        if (!is_array($list)) {
            return $list;
        }

        $directories = [get_template_directory(), get_stylesheet_directory()];

        if (class_exists(\Timber\Timber::class)) {
            $file = new ReflectionClass(\Timber\Timber::class)->getFileName();
            $directories[] = $file === false ? '' : dirname($file);
        }

        foreach (array_unique($directories) as $directory) {
            $path = $directory === '' ? false : realpath($directory);

            if ($path !== false) {
                $list[] = ['file' => $path];
            }
        }

        return $list;
    }
}
