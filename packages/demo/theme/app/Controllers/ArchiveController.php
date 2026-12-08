<?php

declare(strict_types=1);

namespace Demo\Controllers;

use Studiometa\Foehn\Attributes\AsTemplateController;
use Studiometa\Foehn\Contracts\TemplateControllerInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Studiometa\Foehn\Views\TemplateContext;
use WP_Term;

/**
 * Every listing: the journal, post type archives, categories, tags and custom
 * taxonomy terms.
 *
 * `home` is the posts page set in Settings > Reading, the Journal here.
 *
 * A custom taxonomy term page is `taxonomy`, or `taxonomy-<taxonomy>` when a
 * controller declares it, so `taxonomy-*` is what catches the series and the tags.
 */
#[AsTemplateController(['home', 'archive', 'archive-*', 'category', 'tag', 'taxonomy', 'taxonomy-*'])]
final readonly class ArchiveController implements TemplateControllerInterface
{
    public function __construct(
        private ViewEngineInterface $view,
    ) {}

    public function handle(TemplateContext $context): string
    {
        if ($context->posts && method_exists($context->posts, 'pagination')) {
            $context = $context->with('pagination', $context->posts->pagination([
                'mid_size' => 2,
                'end_size' => 1,
            ]));
        }

        // The posts page has no archive title of its own: WordPress gives it "Archives".
        $title = is_home() ? single_post_title('', false) : get_the_archive_title();

        $context = $context->with('archive_title', $title)->with('archive_description', get_the_archive_description());

        $queried = get_queried_object();

        // renderFirst rather than render: a post type archive with no template of
        // its own falls back to the generic one instead of throwing.
        $templates = match (true) {
            is_post_type_archive() => ['pages/archive-' . get_query_var('post_type'), 'pages/archive'],
            is_category() => ['pages/category', 'pages/archive'],
            is_tag() => ['pages/tag', 'pages/archive'],
            is_tax() && $queried instanceof WP_Term => ['pages/taxonomy-' . $queried->taxonomy, 'pages/archive'],
            default => ['pages/archive'],
        };

        return $this->view->renderFirst($templates, $context);
    }
}
