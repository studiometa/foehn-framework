<?php

declare(strict_types=1);

/**
 * Compile two Twig strings and count how many Twig environments Timber builds for them.
 *
 * Run by `SharedTwigEnvironmentTest` through `wp eval-file`. Timber applies the
 * `timber/twig` filter each time it builds an environment, so the count is the number
 * of calls to the filter. One line of output, because `Site::wp()` hands back the last
 * line of a command.
 */

$builds = 0;

add_filter('timber/twig', static function (\Twig\Environment $twig) use (&$builds): \Twig\Environment {
    $builds++;

    return $twig;
});

$first = (string) \Timber\Timber::compile_string("{{ icon('arrow-right') }}");
$second = (string) \Timber\Timber::compile_string("{{ icon('arrow-right') }}");

printf('builds=%d icons=%d', $builds, (int) (str_starts_with($first, '<svg') && $first === $second));
