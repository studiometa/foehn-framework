<?php

declare(strict_types=1);

namespace Demo\Abilities;

use Demo\Models\Project;
use Studiometa\Foehn\Attributes\AsAbility;

/**
 * The published projects, as an ability that AI agents, the REST API and WP-CLI can run.
 *
 * Føhn registers it with `wp_register_ability()`. The input schema comes from the
 * constructor of FindProjectsInput, the output schema from the `@return` tag. Any
 * logged-in user can run it (`read`), and `public: true` shows it to the REST API
 * (`/wp-json/wp-abilities/v1/abilities`) and to the MCP adapter. `readonly: true`
 * tells clients that it only reads data: the REST API runs it with GET.
 */
#[AsAbility(
    name: 'demo/find-projects',
    label: 'Find projects',
    description: 'Finds the published projects of the portfolio, in the curated order of the index. Give a year to get only the projects of that year.',
    capability: 'read',
    public: true,
    readonly: true,
)]
final readonly class FindProjects
{
    /**
     * @return list<ProjectSummary>
     */
    public function __invoke(FindProjectsInput $input): array
    {
        $query = Project::query()
            ->orderBy('menu_order', 'ASC')
            ->limit(max(1, min($input->limit, 100)));

        if ($input->year !== null) {
            $query = $query->whereMeta('year', $input->year, type: 'NUMERIC');
        }

        /** @var list<Project> $projects Timber maps the `project` post type to Project. */
        $projects = $query->get();

        return array_map(
            static fn(Project $project): ProjectSummary => new ProjectSummary(
                id: $project->ID,
                title: $project->title(),
                year: $project->year(),
                series: array_map(static fn($term): string => $term->name, $project->categories()),
                link: $project->link(),
            ),
            $projects,
        );
    }
}
