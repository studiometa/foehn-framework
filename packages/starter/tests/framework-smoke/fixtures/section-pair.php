<?php

declare(strict_types=1);

/**
 * A mu-plugin that `SectionCacheTest` installs for the tests of a multi-section request.
 *
 * The starter's archive declares one section, `posts`. This puts a template directory in
 * front of the theme's, with an archive that declares `posts` and `post-count`, so a
 * request can ask for two sections at once, as a `Fetch` with several sections does.
 *
 * Copied to `web/wp-content/mu-plugins/`, so the starter root is three levels up.
 */
add_filter('timber/locations', static function (array $locations): array {
    $locations['__main__'] ??= [];
    array_unshift($locations['__main__'], dirname(__DIR__, 3) . '/tests/framework-smoke/fixtures/section-pair');

    return $locations;
});
