<?php

declare(strict_types=1);

/**
 * A mu-plugin that `PolylangTest` installs for its file: a translated post type with an
 * archive at `/smoke-projects/`, because the starter has no post type with an archive.
 */
add_action('init', static function (): void {
    register_post_type('smoke_project', [
        'public' => true,
        'label' => 'Smoke projects',
        'has_archive' => 'smoke-projects',
        'rewrite' => ['slug' => 'smoke-projects'],
    ]);
});

add_filter('pll_get_post_types', static function (array $postTypes): array {
    $postTypes['smoke_project'] = 'smoke_project';

    return $postTypes;
});
