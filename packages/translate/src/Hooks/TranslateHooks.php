<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Hooks;

use Studiometa\Foehn\Attributes\AsAction;
use Studiometa\Foehn\Attributes\AsFilter;
use Studiometa\Foehn\Translate\Content\AcfFields;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Review\ReviewAdmin;
use WP_Post;
use WP_Query;
use WP_Term;

/**
 * Every WordPress hook of the translation package. Føhn does not discover the hooks of a package:
 * add this class to `FoehnConfig::$hooks`.
 *
 * Each method calls a service of the package, so a test can use the service alone.
 */
final readonly class TranslateHooks
{
    public function __construct(
        private ContentMeta $meta,
        private AcfFields $acf,
        private ReviewAdmin $review,
    ) {}

    /**
     * Keep the meta of Føhn out of the post meta that Polylang copies or synchronizes.
     *
     * @param array<array-key, string> $keys
     *
     * @return list<string>
     */
    #[AsFilter('pll_copy_post_metas')]
    public function excludeMetaFromPolylang(array $keys): array
    {
        return $this->meta->excludeFromPolylang($keys);
    }

    /**
     * Keep the meta of Føhn out of the term meta that Polylang copies.
     *
     * @param array<array-key, string> $keys
     *
     * @return list<string>
     */
    #[AsFilter('pll_copy_term_metas')]
    public function excludeMetaFromPolylangTerms(array $keys): array
    {
        return $this->meta->excludeFromPolylangTerms($keys);
    }

    /**
     * Keep the ACF fields that Føhn translates out of the meta that Polylang synchronizes.
     *
     * @param array<array-key, string> $keys
     *
     * @return list<string>
     */
    #[AsFilter('pll_copy_post_metas', priority: 30, acceptedArgs: 3)]
    public function excludeAcfFromSync(array $keys, bool $sync = false, int $from = 0): array
    {
        return $this->acf->excludeFromSync($keys, $sync, $from);
    }

    #[AsAction('admin_init')]
    public function registerReview(): void
    {
        $this->review->register();
    }

    #[AsAction('restrict_manage_posts', acceptedArgs: 2)]
    public function reviewDropdown(string $postType, string $which = 'top'): void
    {
        $this->review->dropdown($postType, $which);
    }

    #[AsAction('pre_get_posts')]
    public function reviewFilter(WP_Query $query): void
    {
        $this->review->filter($query);
    }

    /**
     * @param array<string, string> $actions
     *
     * @return array<string, string>
     */
    #[AsFilter('post_row_actions', acceptedArgs: 2)]
    #[AsFilter('page_row_actions', acceptedArgs: 2)]
    public function reviewPostRowActions(array $actions, WP_Post $post): array
    {
        return $this->review->postRowActions($actions, $post);
    }

    /**
     * @param array<string, string> $actions
     *
     * @return array<string, string>
     */
    #[AsFilter('tag_row_actions', acceptedArgs: 2)]
    #[AsFilter('category_row_actions', acceptedArgs: 2)]
    public function reviewTermRowActions(array $actions, WP_Term $term): array
    {
        return $this->review->termRowActions($actions, $term);
    }

    #[AsAction('admin_post_' . ReviewAdmin::ACTION)]
    public function handleReview(): void
    {
        $this->review->handle();
    }

    #[AsAction('admin_notices')]
    public function reviewNotice(): void
    {
        $this->review->notice();
    }

    #[AsAction('add_meta_boxes', acceptedArgs: 2)]
    public function reviewMetaBox(string $postType, mixed $post): void
    {
        $this->review->metaBox($postType, $post);
    }

    #[AsAction('wp_after_insert_post', priority: 99, acceptedArgs: 2)]
    public function reviewPostSaved(int $id, WP_Post $post): void
    {
        $this->review->postSaved($id, $post);
    }

    #[AsAction('saved_term', priority: 99, acceptedArgs: 3)]
    public function reviewTermSaved(int $id, int $taxonomyId, string $taxonomy): void
    {
        $this->review->termSaved($id, $taxonomyId, $taxonomy);
    }
}
