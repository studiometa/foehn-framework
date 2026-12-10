<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Admin;

use Studiometa\Foehn\Attributes\AsAdminColumn;
use Studiometa\Foehn\Attributes\AsAdminFilter;
use WP_Query;

/**
 * The #[AsAdminColumn] and #[AsAdminFilter] declarations of one class, on the
 * classic list table of one post type (`edit.php`).
 *
 * Each public method is the callback of one list table hook, and gets what the
 * hook gives. The request is a parameter, not a read of `$_GET`, so that a test
 * can give one.
 */
final readonly class PostListTable
{
    /** The name of the meta query clause that a column sorted by its meta key adds. */
    public const string SORT_CLAUSE = 'foehn_admin_column_sort';

    /**
     * @param string $postType The post type of the list
     * @param class-string $className The class that declares the columns and the filters,
     *   and holds their methods
     * @param list<AsAdminColumn> $columns In declaration order
     * @param list<AsAdminFilter> $filters In declaration order
     */
    public function __construct(
        public string $postType,
        public string $className,
        public array $columns = [],
        public array $filters = [],
    ) {}

    /**
     * Add the columns to the headers of the list, for `manage_{$postType}_posts_columns`.
     *
     * @param array<string, string> $headers Column id => header HTML
     * @return array<string, string>
     */
    public function addColumns(array $headers): array
    {
        foreach ($this->columns as $column) {
            $headers = self::insert($headers, $column);
        }

        return $headers;
    }

    /**
     * Print the cell of a column, for `manage_{$postType}_posts_custom_column`.
     *
     * The hook fires for each column that WordPress does not draw itself, also the
     * columns of other plugins: a column this table does not declare prints nothing.
     */
    public function printCell(string $column, int $postId): void
    {
        foreach ($this->columns as $declared) {
            if ($declared->key !== $column) {
                continue;
            }

            echo $this->cell($declared, $postId);

            return;
        }
    }

    /**
     * The HTML of one cell.
     *
     * The `render` method returns HTML, and escapes what it prints. Without it,
     * the cell is the escaped value of the `meta` key, or a dash when it is empty,
     * as WordPress shows an empty cell.
     */
    public function cell(AsAdminColumn $column, int $postId): string
    {
        if ($column->render !== null) {
            /** @var callable(int): mixed $render */
            $render = [$this->className, $column->render];

            return (string) $render($postId);
        }

        $text = self::text(get_post_meta($postId, (string) $column->meta, true));

        return $text === '' ? '<span aria-hidden="true">&#8212;</span>' : esc_html($text);
    }

    /**
     * Make the sortable columns sortable, for `manage_edit-{$postType}_sortable_columns`.
     *
     * The `orderby` value of a column is its key: query() reads it back.
     *
     * @param array<string, mixed> $sortable Column id => `orderby` value
     * @return array<string, mixed>
     */
    public function addSortableColumns(array $sortable): array
    {
        foreach ($this->columns as $column) {
            if (!$column->isSortable()) {
                continue;
            }

            $sortable[$column->key] = $column->key;
        }

        return $sortable;
    }

    /**
     * Print the dropdowns above the list, for `restrict_manage_posts`.
     *
     * WordPress puts them in the form of the "Filter" button, which sends their
     * values in the URL.
     *
     * @param array<array-key, mixed> $request The request, as `$_GET`
     */
    public function printFilters(string $postType, string $which, array $request): void
    {
        if ($postType !== $this->postType || $which !== 'top') {
            return;
        }

        foreach ($this->filters as $filter) {
            echo $this->dropdown($filter, self::requested($filter, $request));
        }
    }

    /**
     * The HTML of one dropdown, with a label for screen readers, as WordPress
     * draws its own "All dates" dropdown.
     */
    public function dropdown(AsAdminFilter $filter, ?string $current): string
    {
        $id = 'filter-by-' . $filter->key;
        $html = sprintf(
            '<label class="screen-reader-text" for="%s">%s</label><select name="%s" id="%s"><option value="">%s</option>',
            esc_attr($id),
            esc_html($filter->label),
            esc_attr($filter->key),
            esc_attr($id),
            esc_html($filter->label),
        );

        foreach ($filter->options as $value => $label) {
            $html .= sprintf(
                '<option value="%s"%s>%s</option>',
                esc_attr((string) $value),
                (string) $value === $current ? ' selected="selected"' : '',
                esc_html($label),
            );
        }

        return $html . '</select>';
    }

    /**
     * Filter and sort the list, for `pre_get_posts`.
     *
     * Only the main query of this post type's list changes. A filter applies when
     * the request holds one of its options; any other value is ignored, so the URL
     * cannot put a value of its own in the query. A column sorts when the list is
     * ordered by its key.
     *
     * @param array<array-key, mixed> $request The request, as `$_GET`
     */
    public function query(WP_Query $query, array $request): void
    {
        if (!$query->is_main_query() || $query->get('post_type') !== $this->postType) {
            return;
        }

        foreach ($this->filters as $filter) {
            $value = self::requested($filter, $request);

            if ($value !== null) {
                $this->filter($query, $filter, $value);
            }
        }

        $orderby = $query->get('orderby');

        foreach ($this->columns as $column) {
            if (!($column->isSortable() && $orderby === $column->key)) {
                continue;
            }

            $this->sort($query, $column);
        }
    }

    /**
     * Keep the posts whose `meta` is the value, or let the `query` method do it.
     */
    private function filter(WP_Query $query, AsAdminFilter $filter, string $value): void
    {
        if ($filter->query !== null) {
            /** @var callable(WP_Query, string): void $method */
            $method = [$this->className, $filter->query];
            $method($query, $value);

            return;
        }

        self::addMetaClause($query, ['key' => (string) $filter->meta, 'value' => $value]);
    }

    /**
     * Sort the list by the column, through its `sort` method or by its `meta` key.
     *
     * `meta_key` with `orderby: meta_value` would drop each post with no value for
     * the key from the list. The named NOT EXISTS clause is a LEFT JOIN on the key
     * instead: a post with no value stays in the list, at the start or at the end.
     * The EXISTS clause beside it keeps the posts that have a value.
     */
    private function sort(WP_Query $query, AsAdminColumn $column): void
    {
        $order = strtoupper((string) $query->get('order')) === 'ASC' ? 'ASC' : 'DESC';

        if ($column->sort !== null) {
            /** @var callable(WP_Query, string): void $method */
            $method = [$this->className, $column->sort];
            $method($query, $order);

            return;
        }

        $key = (string) $column->meta;

        self::addMetaClause($query, [
            'relation' => 'OR',
            self::SORT_CLAUSE => [
                'key' => $key,
                'compare' => 'NOT EXISTS',
                'type' => $column->numeric ? 'NUMERIC' : 'CHAR',
            ],
            ['key' => $key, 'compare' => 'EXISTS'],
        ]);
        $query->set('orderby', [self::SORT_CLAUSE => $order]);
    }

    /**
     * Add a clause to the meta query, and keep the clauses already there.
     *
     * @param array<array-key, mixed> $clause
     */
    private static function addMetaClause(WP_Query $query, array $clause): void
    {
        $metaQuery = $query->get('meta_query');
        $metaQuery = is_array($metaQuery) ? $metaQuery : [];
        $metaQuery[] = $clause;

        $query->set('meta_query', $metaQuery);
    }

    /**
     * The value of a filter in the request, when it is one of the filter's options.
     *
     * @param array<array-key, mixed> $request
     */
    private static function requested(AsAdminFilter $filter, array $request): ?string
    {
        $raw = $request[$filter->key] ?? null;

        if (!is_string($raw) || $raw === '') {
            return null;
        }

        $value = sanitize_text_field(wp_unslash($raw));

        foreach (array_keys($filter->options) as $option) {
            if ((string) $option === $value) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Put a column in the headers: after the `after` column, else before the date
     * column, else at the end.
     *
     * @param array<string, string> $headers
     * @return array<string, string>
     */
    private static function insert(array $headers, AsAdminColumn $column): array
    {
        unset($headers[$column->key]);

        $keys = array_keys($headers);
        $after = $column->after !== null ? array_search($column->after, $keys, true) : false;
        $position = $after !== false ? $after + 1 : array_search('date', $keys, true);

        if ($position === false) {
            return $headers + [$column->key => esc_html($column->label)];
        }

        return (
            array_slice($headers, 0, $position, true)
            + [$column->key => esc_html($column->label)]
            + array_slice($headers, $position, null, true)
        );
    }

    /**
     * A meta value as text: a scalar as it is, a list joined with commas.
     */
    private static function text(mixed $value): string
    {
        if (is_array($value)) {
            return implode(', ', array_filter(
                array_map(self::text(...), $value),
                static fn(string $item): bool => $item !== '',
            ));
        }

        return is_scalar($value) ? (string) $value : '';
    }
}
