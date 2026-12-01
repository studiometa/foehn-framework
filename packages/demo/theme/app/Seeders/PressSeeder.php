<?php

declare(strict_types=1);

namespace Demo\Seeders;

use RuntimeException;
use Studiometa\Foehn\Attributes\AsSeeder;
use Studiometa\Foehn\Contracts\SeederInterface;

/**
 * Press quotes on two projects and their French translations, in the ACF fields of
 * Demo\Fields\ProjectPressFields.
 *
 * Written with update_field(), which stores each value with the field key ACF needs
 * to read a group back. The free ACF plugin must be active: the demo requires it.
 *
 * Runs after ProjectSeeder, which writes the projects and their translations.
 */
#[AsSeeder(order: 25, description: 'Press quotes on two projects, in ACF fields')]
final class PressSeeder implements SeederInterface
{
    private const array PRESS = [
        'corridors' => [
            'quote' => 'Corridors finds a whole architecture in the parts of a building nobody designs to be seen.',
            'source' => 'Contrejour Review, spring 2025',
            'url' => 'https://example.com/contrejour/corridors',
            'title' => 'Read the review',
            'fr' => [
                'quote' => 'Couloirs trouve toute une architecture dans les parties d’un bâtiment que personne ne conçoit pour être vues.',
                'source' => 'Contrejour Review, printemps 2025',
                'title' => 'Lire la critique',
            ],
        ],
        'winter' => [
            'quote' => 'Three winters, one valley, and almost no grey.',
            'source' => 'Water Journal, issue 12',
            'url' => 'https://example.com/water-journal/winter',
            'title' => 'Read the article',
            'fr' => [
                'quote' => 'Trois hivers, une vallée, et presque aucun gris.',
                'source' => 'Water Journal, numéro 12',
                'title' => 'Lire l’article',
            ],
        ],
    ];

    public function run(): void
    {
        if (!function_exists('update_field')) {
            throw new RuntimeException('ACF is not active. Run `wp plugin activate advanced-custom-fields` first.');
        }

        foreach (self::PRESS as $slug => $press) {
            $project = get_page_by_path($slug, OBJECT, 'project');

            if ($project === null) {
                throw new RuntimeException("the {$slug} project does not exist. Run ProjectSeeder first.");
            }

            self::write($project->ID, $press);
            self::write(Translations::french('project', $slug), [...$press, ...$press['fr']]);
        }
    }

    /**
     * @param array<string, mixed> $press
     */
    private static function write(int $id, array $press): void
    {
        update_field('press_quote', $press['quote'], $id);
        update_field('press_source', $press['source'], $id);
        update_field(
            'press_link',
            [
                'link' => ['url' => $press['url'], 'title' => $press['title'], 'target' => '_blank'],
                'style' => 'link',
            ],
            $id,
        );
    }
}
