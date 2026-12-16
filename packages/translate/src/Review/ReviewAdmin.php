<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Review;

use Studiometa\Foehn\Attributes\AsAction;
use Studiometa\Foehn\Attributes\AsFilter;
use Studiometa\Foehn\Translate\Content\ContentMeta;
use Studiometa\Foehn\Translate\Content\Review;
use WP_Post;
use WP_Query;
use WP_Term;

use function Studiometa\Foehn\multilingual;

/**
 * The tools of the admin to review the translations of Føhn, with the native screens of WordPress.
 *
 * - A "Translation" column in the list table of each translated post type and each translated taxonomy. It is
 *   blank on a translation that a person wrote.
 * - A filter of the list table of posts, with one meta query on {@see ContentMeta::REVIEW}.
 * - "Mark as reviewed" as a row action, and as a bulk action for posts. The row action is a link with a nonce
 *   to `admin-post.php`, and it needs the capability to edit the post or the term.
 * - A box in the editor of a post, with the state and the same link.
 * - Hooks that keep the stored state up to date when a person saves a translation or its source.
 */
final readonly class ReviewAdmin
{
    /** The `action` of the `admin-post.php` request. */
    public const string ACTION = 'foehn_translate_review';

    /** The id of the column of the list tables. */
    public const string COLUMN = 'foehn_translate_review';

    /** The query argument of the filter of the list table of posts. */
    public const string FILTER = 'foehn_review';

    /** The name of the bulk action. */
    public const string BULK = 'foehn_translate_review';

    /** The query argument that carries the number of translations that were marked, to the notice. */
    public const string NOTICE = 'foehn_reviewed';

    public function __construct(
        private Reviews $reviews,
    ) {}

    /**
     * Register the hooks of the post types and the taxonomies that the multilingual plugin translates. They have
     * dynamic names, so discovery cannot register them.
     */
    #[AsAction('admin_init')]
    public function register(): void
    {
        $multilingual = multilingual();

        if ($multilingual === null) {
            return;
        }

        foreach (get_post_types(['show_ui' => true]) as $type) {
            if ($type === 'attachment' || !$multilingual->isTranslatedPostType($type)) {
                continue;
            }

            add_filter("manage_{$type}_posts_columns", $this->columns(...));
            add_action("manage_{$type}_posts_custom_column", $this->postCell(...), 10, 2);
            add_filter("bulk_actions-edit-{$type}", $this->bulkActions(...));
            add_filter("handle_bulk_actions-edit-{$type}", $this->bulk(...), 10, 3);
        }

        foreach (get_taxonomies(['show_ui' => true]) as $taxonomy) {
            if (!$multilingual->isTranslatedTaxonomy($taxonomy)) {
                continue;
            }

            add_filter("manage_edit-{$taxonomy}_columns", $this->columns(...));
            add_filter("manage_{$taxonomy}_custom_column", $this->termCell(...), 10, 3);
        }
    }

    /**
     * @param array<string, string> $columns
     *
     * @return array<string, string>
     */
    public function columns(array $columns): array
    {
        $columns[self::COLUMN] = __('Translation', 'foehn');

        return $columns;
    }

    public function postCell(string $column, int $id): void
    {
        if ($column === self::COLUMN) {
            echo esc_html($this->reviews->post($id)?->label() ?? '');
        }
    }

    public function termCell(string $content, string $column, int $id): string
    {
        return $column === self::COLUMN ? $content . esc_html($this->reviews->term($id)?->label() ?? '') : $content;
    }

    /**
     * @param array<string, string> $actions
     *
     * @return array<string, string>
     */
    public function bulkActions(array $actions): array
    {
        $actions[self::BULK] = __('Mark as reviewed', 'foehn');

        return $actions;
    }

    /**
     * Mark the selected translations as reviewed. WordPress checked the nonce of the list table.
     *
     * @param array<array-key, int|string> $ids
     */
    public function bulk(string $redirect, string $action, array $ids): string
    {
        if ($action !== self::BULK) {
            return $redirect;
        }

        $count = 0;

        foreach ($ids as $id) {
            $id = (int) $id;

            if (current_user_can('edit_post', $id) && $this->reviews->approvePost($id)) {
                $count++;
            }
        }

        return add_query_arg(self::NOTICE, $count, $redirect);
    }

    /**
     * The filter of the list table of posts.
     */
    #[AsAction('restrict_manage_posts', acceptedArgs: 2)]
    public function dropdown(string $postType, string $which = 'top'): void
    {
        if ($which !== 'top' || !(multilingual()?->isTranslatedPostType($postType) ?? false)) {
            return;
        }

        $current = $this->requested();

        printf('<select name="%s">', esc_attr(self::FILTER));
        printf('<option value="">%s</option>', esc_html__('All translation states', 'foehn'));

        foreach ([Review::Machine, Review::Reviewed, Review::Edited, Review::Outdated] as $state) {
            printf(
                '<option value="%s"%s>%s</option>',
                esc_attr($state->value),
                $current === $state->value ? ' selected="selected"' : '',
                esc_html($state->label()),
            );
        }

        echo '</select>';
    }

    /**
     * Filter the main query of the list table of posts on the stored review state.
     */
    #[AsAction('pre_get_posts')]
    public function filter(WP_Query $query): void
    {
        $states = Review::filter($this->requested());

        if ($states === [] || !is_admin() || !$query->is_main_query()) {
            return;
        }

        $meta = $query->get('meta_query');
        $meta = is_array($meta) ? $meta : [];
        $meta[] = [
            'key' => ContentMeta::REVIEW,
            'value' => array_map(static fn(Review $state): string => $state->value, $states),
            'compare' => 'IN',
        ];

        $query->set('meta_query', $meta);
    }

    /**
     * @param array<string, string> $actions
     *
     * @return array<string, string>
     */
    #[AsFilter('post_row_actions', acceptedArgs: 2)]
    #[AsFilter('page_row_actions', acceptedArgs: 2)]
    public function postRowActions(array $actions, WP_Post $post): array
    {
        if ($this->reviews->post($post->ID)?->needsPerson() === true && current_user_can('edit_post', $post->ID)) {
            $actions[self::ACTION] = $this->link('post', $post->ID);
        }

        return $actions;
    }

    /**
     * @param array<string, string> $actions
     *
     * @return array<string, string>
     */
    #[AsFilter('tag_row_actions', acceptedArgs: 2)]
    #[AsFilter('category_row_actions', acceptedArgs: 2)]
    public function termRowActions(array $actions, WP_Term $term): array
    {
        if (
            $this->reviews->term($term->term_id)?->needsPerson() === true
            && current_user_can('edit_term', $term->term_id)
        ) {
            $actions[self::ACTION] = $this->link('term', $term->term_id);
        }

        return $actions;
    }

    /**
     * The request of the link "Mark as reviewed". It needs the nonce of the item and the capability to edit it.
     */
    #[AsAction('admin_post_' . self::ACTION)]
    public function handle(): void
    {
        $kind = $this->argument('kind');
        $id = absint($_GET['id'] ?? 0);

        if (
            !in_array($kind, ['post', 'term'], true)
            || $id === 0
            || wp_verify_nonce($this->argument('_wpnonce', false), self::nonceAction($kind, $id)) === false
            || !current_user_can($kind === 'term' ? 'edit_term' : 'edit_post', $id)
        ) {
            wp_die(esc_html__('You are not allowed to review this translation.', 'foehn'), '', ['response' => 403]);

            return;
        }

        $done = $kind === 'term' ? $this->reviews->approveTerm($id) : $this->reviews->approvePost($id);
        $base = wp_validate_redirect((string) wp_get_referer(), admin_url());

        wp_safe_redirect(add_query_arg(self::NOTICE, (int) $done, $base));
    }

    /**
     * Tell how many translations were marked as reviewed.
     */
    #[AsAction('admin_notices')]
    public function notice(): void
    {
        if (!isset($_GET[self::NOTICE])) {
            return;
        }

        $count = absint($_GET[self::NOTICE]);

        printf(
            '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
            $count > 0 ? 'success' : 'warning',
            esc_html(
                $count > 0
                    ? sprintf(
                        _n(
                            '%d translation marked as reviewed.',
                            '%d translations marked as reviewed.',
                            $count,
                            'foehn',
                        ),
                        $count,
                    )
                    : __('There was no translation to mark as reviewed.', 'foehn'),
            ),
        );
    }

    /**
     * The box of the state, in the editor of a translation of Føhn.
     */
    #[AsAction('add_meta_boxes', acceptedArgs: 2)]
    public function metaBox(string $postType, mixed $post): void
    {
        if ($post instanceof WP_Post && $this->reviews->post($post->ID) !== null) {
            add_meta_box(
                'foehn-translate-review',
                __('Machine translation', 'foehn'),
                $this->renderMetaBox(...),
                $postType,
                'side',
            );
        }
    }

    public function renderMetaBox(WP_Post $post): void
    {
        $review = $this->reviews->post($post->ID);

        if ($review === null) {
            return;
        }

        printf('<p>%s</p>', esc_html(sprintf(__('State: %s', 'foehn'), $review->label())));

        if ($review->needsPerson() && current_user_can('edit_post', $post->ID)) {
            printf('<p>%s</p>', $this->link('post', $post->ID, 'button'));
        }
    }

    /**
     * Keep the stored state up to date after a post is saved: a person changed a translation, or the source.
     */
    #[AsAction('wp_after_insert_post', priority: 99, acceptedArgs: 2)]
    public function postSaved(int $id, WP_Post $post): void
    {
        if ($post->post_type !== 'revision') {
            $this->reviews->refreshAroundPost($post);
        }
    }

    /**
     * Keep the stored state up to date after a term is saved.
     */
    #[AsAction('saved_term', priority: 99, acceptedArgs: 3)]
    public function termSaved(int $id, int $taxonomyId, string $taxonomy): void
    {
        $this->reviews->refreshAroundTerm($id, $taxonomy);
    }

    public static function nonceAction(string $kind, int $id): string
    {
        return self::ACTION . '_' . $kind . '_' . $id;
    }

    /**
     * The link "Mark as reviewed" of a post or of a term.
     */
    private function link(string $kind, int $id, string $class = ''): string
    {
        $url = wp_nonce_url(
            add_query_arg(['action' => self::ACTION, 'kind' => $kind, 'id' => $id], admin_url('admin-post.php')),
            self::nonceAction($kind, $id),
        );

        return sprintf(
            '<a href="%s"%s>%s</a>',
            esc_url($url),
            $class === '' ? '' : ' class="' . esc_attr($class) . '"',
            esc_html__('Mark as reviewed', 'foehn'),
        );
    }

    /**
     * The value of the filter that the request asks for, or an empty string.
     */
    private function requested(): string
    {
        $value = $_GET[self::FILTER] ?? '';

        return is_string($value) ? sanitize_key($value) : '';
    }

    private function argument(string $name, bool $key = true): string
    {
        $value = $_GET[$name] ?? '';

        if (!is_string($value)) {
            return '';
        }

        return $key ? sanitize_key($value) : sanitize_text_field($value);
    }
}
