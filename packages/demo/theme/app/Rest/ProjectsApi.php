<?php

declare(strict_types=1);

namespace Demo\Rest;

use Demo\Models\Project;
use Studiometa\Foehn\Attributes\AsRestRoute;
use WP_REST_Request;
use WP_REST_Response;

use function Studiometa\Foehn\multilingual;

/**
 * The projects as JSON, under /wp-json/demo/v1/.
 *
 * #[AsRestRoute] goes on each method, one route each. `permission: 'public'` opens a
 * route to everyone. Any other string names a method of this class that decides,
 * here `canSeeDrafts()`. With no permission at all, a route asks for `edit_posts`.
 */
final readonly class ProjectsApi
{
    /**
     * Every published project in one language, in the curated order of the index.
     *
     * The language is `?lang=fr`, or the default language, as on the routes of
     * WordPress with Polylang. A REST request has no language of its own.
     */
    #[AsRestRoute('demo/v1', '/projects', permission: 'public')]
    public function index(WP_REST_Request $request): WP_REST_Response
    {
        $query = Project::query()->orderBy('menu_order', 'ASC')->limit(100);
        $language = $request->get_param('lang');
        $language = is_string($language) && $language !== '' ? $language : multilingual()?->defaultLanguage();

        if ($language !== null) {
            $query = $query->set('lang', $language);
        }

        /** @var list<Project> $projects Timber maps the `project` post type to Project. */
        $projects = $query->get();

        return new WP_REST_Response(array_map(self::summary(...), $projects));
    }

    /** Projects still in draft, for the people who write them. */
    #[AsRestRoute('demo/v1', '/projects/drafts', permission: 'canSeeDrafts')]
    public function drafts(WP_REST_Request $request): WP_REST_Response
    {
        /** @var list<Project> $projects Timber maps the `project` post type to Project. */
        $projects = Project::query()->status('draft')->limit(100)->get();

        return new WP_REST_Response(array_map(self::summary(...), $projects));
    }

    public function canSeeDrafts(WP_REST_Request $request): bool
    {
        return current_user_can('edit_posts');
    }

    /**
     * @return array{id: int, title: string, year: ?int, series: list<string>, link: string}
     */
    private static function summary(Project $project): array
    {
        return [
            'id' => $project->ID,
            'title' => $project->title(),
            'year' => $project->year(),
            'series' => array_map(static fn($term): string => $term->name, $project->categories()),
            'link' => $project->link(),
        ];
    }
}
