<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Discovery;

use Studiometa\Foehn\Admin\PostListTable;
use Studiometa\Foehn\Attributes\AsAdminColumn;
use Studiometa\Foehn\Attributes\AsAdminFilter;
use Studiometa\Foehn\Attributes\AsDiscovery;
use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Attributes\AsTimberModel;
use Studiometa\Foehn\Discovery\Concerns\IsWpDiscovery;
use Tempest\Discovery\Discovery;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;
use WP_Query;

/**
 * Discovers classes marked with #[AsAdminColumn] or #[AsAdminFilter] and adds
 * the columns and the dropdowns to the admin list of their post type.
 *
 * The list table hooks fire only in the admin, so apply() adds them only there,
 * on `init`. Each class gets one PostListTable, whose methods are the callbacks
 * of the hooks that own the API: `manage_{$postType}_posts_columns`,
 * `manage_{$postType}_posts_custom_column`,
 * `manage_edit-{$postType}_sortable_columns`, `restrict_manage_posts` and
 * `pre_get_posts`.
 */
#[AsDiscovery(phase: DiscoveryPhase::Main)]
final class AdminListDiscovery implements Discovery
{
    use IsWpDiscovery;

    public function __construct(
        private readonly DiscoveryProblems $problems,
    ) {}

    /**
     * Discover the column and filter declarations on a class.
     */
    public function discover(DiscoveryLocation $location, ClassReflector $class): void
    {
        if (!$this->isConcrete($class)) {
            return;
        }

        $reflection = $class->getReflection();

        foreach ([AsAdminColumn::class, AsAdminFilter::class] as $attributeClass) {
            foreach ($reflection->getAttributes($attributeClass) as $reflected) {
                $attribute = $reflected->newInstance();
                // Resolved here rather than in apply(): the inference reads other
                // attributes off the class, and apply() runs from the cache.
                $postType = $attribute->postType ?? $this->inferPostType($class);
                $problem = $this->problem($class, $attribute, $postType);

                if ($problem !== null) {
                    $name = $attribute instanceof AsAdminColumn ? '#[AsAdminColumn]' : '#[AsAdminFilter]';
                    $this->problems->report($location, $class->getName(), $name, ...$problem);

                    continue;
                }

                $this->addItem($location, [
                    'attribute' => $attribute,
                    'className' => $class->getName(),
                    'postType' => $postType,
                ]);
            }
        }
    }

    /**
     * Add the columns and the filters to the list tables, in the admin only.
     */
    public function apply(): void
    {
        if (!is_admin()) {
            return;
        }

        foreach ($this->tables() as $table) {
            $this->register($table);
        }
    }

    /**
     * One table for each class and post type, with its declarations in order.
     *
     * @return list<PostListTable>
     */
    public function tables(): array
    {
        /** @var array<string, array{postType: string, className: class-string, columns: list<AsAdminColumn>, filters: list<AsAdminFilter>}> $groups */
        $groups = [];

        foreach ($this->getItems() as $item) {
            /** @var array{attribute: AsAdminColumn|AsAdminFilter, className: class-string, postType: string} $item */
            $className = $item['className'];
            $postType = $item['postType'];
            $group = $className . '@' . $postType;
            $groups[$group] ??= ['postType' => $postType, 'className' => $className, 'columns' => [], 'filters' => []];

            if ($item['attribute'] instanceof AsAdminColumn) {
                $groups[$group]['columns'][] = $item['attribute'];

                continue;
            }

            $groups[$group]['filters'][] = $item['attribute'];
        }

        return array_values(array_map(
            static fn(array $group): PostListTable => new PostListTable(
                $group['postType'],
                $group['className'],
                $group['columns'],
                $group['filters'],
            ),
            $groups,
        ));
    }

    /**
     * Add the hooks of one table. A table with no sortable column and no filter
     * leaves the query alone.
     */
    private function register(PostListTable $table): void
    {
        $postType = $table->postType;

        if ($table->columns !== []) {
            add_filter("manage_{$postType}_posts_columns", $table->addColumns(...));
            add_action("manage_{$postType}_posts_custom_column", $table->printCell(...), 10, 2);
            add_filter("manage_edit-{$postType}_sortable_columns", $table->addSortableColumns(...));
        }

        if ($table->filters !== []) {
            add_action(
                'restrict_manage_posts',
                // The value is checked against the options in PostListTable.
                static fn(string $type, string $which = 'top') => $table->printFilters($type, $which, $_GET),
                10,
                2,
            );
        }

        $sorts = array_filter($table->columns, static fn(AsAdminColumn $column): bool => $column->isSortable());

        if ($sorts !== [] || $table->filters !== []) {
            add_action('pre_get_posts', static fn(WP_Query $query) => $table->query($query, $_GET));
        }
    }

    /**
     * The post type of the class: its own #[AsPostType], or the type its
     * #[AsTimberModel] maps, for a post type registered elsewhere.
     */
    private function inferPostType(ClassReflector $class): ?string
    {
        return $class->getAttribute(AsPostType::class)->name ?? $class->getAttribute(AsTimberModel::class)?->name;
    }

    /**
     * What is wrong with a declaration, and the fix, or null when nothing is.
     *
     * @return array{reason: string, fix: string}|null
     */
    private function problem(ClassReflector $class, AsAdminColumn|AsAdminFilter $attribute, ?string $postType): ?array
    {
        $name = $attribute instanceof AsAdminColumn ? 'AsAdminColumn' : 'AsAdminFilter';
        $subject = sprintf("#[%s(key: '%s')] on %s", $name, $attribute->key, $class->getName());

        if ($postType === null || $postType === '') {
            return [
                'reason' => sprintf('%s has no post type, so there is no list to add it to.', $subject),
                'fix' => 'Declare it on a class with #[AsPostType] or #[AsTimberModel], or set postType.',
            ];
        }

        return $attribute instanceof AsAdminColumn
            ? $this->columnProblem($class, $attribute, $subject)
            : $this->filterProblem($class, $attribute, $subject);
    }

    /**
     * @return array{reason: string, fix: string}|null
     */
    private function columnProblem(ClassReflector $class, AsAdminColumn $column, string $subject): ?array
    {
        if ($column->meta === null && $column->render === null) {
            return [
                'reason' => sprintf('%s has no meta key and no render method, so its cells are empty.', $subject),
                'fix' => 'Set `meta` to the meta key to show, or `render` to a public static method.',
            ];
        }

        if ($column->sortable && $column->sort === null && $column->meta === null) {
            return [
                'reason' => sprintf('%s is sortable, but has no meta key and no sort method to sort by.', $subject),
                'fix' => 'Set `meta`, or `sort` to a public static method.',
            ];
        }

        if ($column->render !== null) {
            $problem = $this->methodProblem($class, $subject, 'render', $column->render, 'int $postId): string');

            if ($problem !== null) {
                return $problem;
            }
        }

        if ($column->sort === null) {
            return null;
        }

        return $this->methodProblem($class, $subject, 'sort', $column->sort, 'WP_Query $query, string $order): void');
    }

    /**
     * @return array{reason: string, fix: string}|null
     */
    private function filterProblem(ClassReflector $class, AsAdminFilter $filter, string $subject): ?array
    {
        if ($filter->options === []) {
            return [
                'reason' => sprintf('%s has no options, so its dropdown is empty.', $subject),
                'fix' => 'Add `options` as value => label.',
            ];
        }

        if ($filter->meta === null && $filter->query === null) {
            return [
                'reason' => sprintf('%s has no meta key and no query method, so it filters nothing.', $subject),
                'fix' => 'Set `meta` to the meta key to compare, or `query` to a public static method.',
            ];
        }

        if ($filter->query === null) {
            return null;
        }

        return $this->methodProblem($class, $subject, 'query', $filter->query, 'WP_Query $query, string $value): void');
    }

    /**
     * A callback has to be a public static method of the declaring class.
     *
     * Static because the declaring class is usually a Timber model: `Timber\Post`
     * declares a protected constructor, so there is nothing to call an instance
     * method on.
     *
     * @return array{reason: string, fix: string}|null
     */
    private function methodProblem(
        ClassReflector $class,
        string $subject,
        string $parameter,
        string $method,
        string $signature,
    ): ?array {
        $reflection = $class->getReflection();
        $fix = sprintf(
            'Add `public static function %s(%s` to %s, or remove `%s`.',
            $method,
            $signature,
            $class->getName(),
            $parameter,
        );

        if (!$reflection->hasMethod($method)) {
            return [
                'reason' => sprintf('%s names a %s method %s() that does not exist.', $subject, $parameter, $method),
                'fix' => $fix,
            ];
        }

        $reflected = $reflection->getMethod($method);

        if (!$reflected->isPublic() || !$reflected->isStatic()) {
            return [
                'reason' => sprintf(
                    '%s names %s() as its %s method, which must be public static: the declaring class is not instantiated.',
                    $subject,
                    $method,
                    $parameter,
                ),
                'fix' => sprintf('Declare %s::%s() as `public static`.', $class->getName(), $method),
            ];
        }

        return null;
    }
}
