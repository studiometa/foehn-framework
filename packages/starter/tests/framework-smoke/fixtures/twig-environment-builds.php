<?php

declare(strict_types=1);

/**
 * Compile two Twig strings and count how many Twig environments Timber builds for them.
 *
 * Run by `SharedTwigEnvironmentTest` through `wp eval-file`. Timber applies the
 * `timber/twig` filter each time it builds an environment, so the count is the number
 * of calls to the filter. It also renders an `@svg` template of studiometa/ui through
 * `Timber::compile()`: with a shared environment, Timber builds a loader for each render,
 * and the namespace must reach that loader. One line of output, because `Site::wp()` hands back the last
 * line of a command.
 */

$builds = 0;

add_filter('timber/twig', static function (\Twig\Environment $twig) use (&$builds): \Twig\Environment {
    $builds++;

    return $twig;
});

$first = (string) \Timber\Timber::compile_string("{{ icon('arrow-right') }}");
$second = (string) \Timber\Timber::compile_string("{{ icon('arrow-right') }}");

// Counted before the `@svg` render, which builds one more environment without sharing.
$stringBuilds = $builds;
$svg = (string) \Timber\Timber::compile('@svg/chevron.svg');

printf(
    'builds=%d icons=%d ui=%d',
    $stringBuilds,
    (int) (str_starts_with($first, '<svg') && $first === $second),
    (int) str_contains($svg, '<svg'),
);
