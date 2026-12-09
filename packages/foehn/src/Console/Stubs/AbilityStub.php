<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Console\Stubs;

use Studiometa\Foehn\Attributes\AsAbility;
use Tempest\Discovery\SkipDiscovery;
use WP_Post;

/**
 * An ability: one task that AI agents, the REST API and WP-CLI can run.
 *
 * The input schema comes from the constructor of the input class, and the output
 * schema from the return type. `capability` decides who can run the ability.
 * `readonly: true` tells clients that the ability only reads data: the REST API
 * then runs it with GET. Remove it when the ability changes data.
 */
#[SkipDiscovery]
#[AsAbility(
    name: 'theme/dummy-ability',
    label: 'Dummy ability',
    description: 'Dummy ability.',
    capability: 'edit_posts',
    readonly: true,
)]
final readonly class AbilityStub
{
    /**
     * @return list<string> The titles of the published posts that match the query
     */
    public function __invoke(AbilityInputStub $input): array
    {
        $posts = get_posts([
            's' => $input->query,
            'posts_per_page' => $input->limit,
            'post_status' => 'publish',
        ]);

        return array_values(array_map(static fn(WP_Post|int $post): string => get_the_title($post), $posts));
    }
}
