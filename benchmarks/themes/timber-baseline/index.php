<?php

/**
 * Every request: the starter's template controllers and its global context
 * provider, in plain PHP (Føhn: TemplateControllerDiscovery, TimberViewEngine).
 */

declare(strict_types=1);

use Timber\Timber;

$context = Timber::context();

// Starter: App\ContextProviders\GlobalContextProvider.
$context['current_year'] = date('Y');
$context['is_home'] = is_front_page();

$post = $context['post'] ?? null;

if (is_404()) {
    // Starter: Error404Controller.
    $templates = ['pages/404.twig'];
} elseif (is_singular() && $post instanceof \Timber\Post && post_password_required($post->ID)) {
    // Starter: SingleController and PageController, a protected post.
    $templates = ['pages/password.twig'];
} elseif (is_page()) {
    // Starter: PageController.
    $templates = ["pages/page-{$post?->slug}.twig", 'pages/page.twig'];
} elseif (is_singular()) {
    // Starter: SingleController.
    $templates = [
        "pages/single-{$post?->post_type}-{$post?->slug}.twig",
        "pages/single-{$post?->post_type}.twig",
        'pages/single.twig',
    ];
} else {
    // Starter: ArchiveController (front page, home, archives, terms).
    $posts = $context['posts'] ?? null;

    if ($posts && method_exists($posts, 'pagination')) {
        $context['pagination'] = $posts->pagination(['mid_size' => 2, 'end_size' => 1]);
    }

    $context['archive_title'] = get_the_archive_title();
    $context['archive_description'] = get_the_archive_description();

    $queried = get_queried_object();
    $templates = match (true) {
        is_post_type_archive() => [
            'pages/archive-' . ($queried instanceof WP_Post_Type ? $queried->name : '') . '.twig',
            'pages/archive.twig',
        ],
        is_category() => ['pages/category.twig', 'pages/archive.twig'],
        is_tag() => ['pages/tag.twig', 'pages/archive.twig'],
        default => ['pages/archive.twig'],
    };
}

Timber::render($templates, $context);
