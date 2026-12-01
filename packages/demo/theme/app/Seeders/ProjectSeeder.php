<?php

declare(strict_types=1);

namespace Demo\Seeders;

use Studiometa\Foehn\Attributes\AsSeeder;
use Studiometa\Foehn\Contracts\SeederInterface;
use Studiometa\Foehn\Seeders\Upsert;

/**
 * The six series in English and in French, each with its gallery, cover, series and tags.
 *
 * A French project copies the meta of the English one, and `fr` gives the values that
 * change. The two share their photographs: a gallery is a list of attachments, and
 * the attachments have no language.
 *
 * Runs after MediaSeeder: a gallery is the attachments of its series.
 */
#[AsSeeder(order: 20, description: 'The six projects, with their galleries')]
final class ProjectSeeder implements SeederInterface
{
    private const array PROJECTS = [
        'corridors' => [
            'title' => 'Corridors',
            'excerpt' => 'Six months spent in the circulation spaces of office buildings, photographing what nobody looks at on the way through.',
            'content' => "<p>The series began with a delay: two hours waiting in a lobby, and nothing to look at but a corridor. Office buildings treat their circulation as plumbing — no intention, no display. That is exactly what makes them photogenic. The light is blunt, the lines are clean, and nothing has been arranged to be seen.</p>\n<p>Shot on film, square negatives cropped to 4:3 at the print stage.</p>",
            'client' => 'Self-initiated',
            'year' => 2024,
            'location' => 'Strasbourg, Basel',
            'camera' => 'Hasselblad 500C/M — Ilford HP5+',
            'category' => 'Architecture',
            'tags' => ['film', 'self-initiated'],
            'format' => 'medium',
            'credits' => "Prints: Atelier Lumière\nScans: Studio Halde",
            'prints' => true,
            'fr' => [
                'slug' => 'couloirs',
                'title' => 'Couloirs',
                'excerpt' => 'Six mois passés dans les espaces de circulation d’immeubles de bureaux, à photographier ce que personne ne regarde en passant.',
                'content' => "<p>La série a commencé par un retard : deux heures d’attente dans un hall, et rien d’autre à regarder qu’un couloir. Les immeubles de bureaux traitent leurs circulations comme de la plomberie — sans intention, sans mise en scène. C’est précisément ce qui les rend photogéniques. La lumière est franche, les lignes sont nettes, et rien n’a été arrangé pour être vu.</p>\n<p>Photographié sur film, négatifs carrés recadrés en 4:3 au tirage.</p>",
                'client' => 'Projet personnel',
                'location' => 'Strasbourg, Bâle',
                'credits' => "Tirages : Atelier Lumière\nNumérisation : Studio Halde",
            ],
        ],
        'silhouettes' => [
            'title' => 'Silhouettes',
            'excerpt' => 'Bodies against the light, reduced to an outline. What is left of a portrait once you take the face away.',
            'content' => "<p>Is a portrait without a face still a portrait? The series started as a constraint on a commission — a client who wanted nobody identifiable — and carried on long after the work was delivered.</p>\n<p>Every frame is a single exposure. No outline has been retouched.</p>",
            'client' => 'Contrejour Review',
            'year' => 2023,
            'location' => 'Studio, Strasbourg',
            'camera' => 'Nikon FM2 — Kodak Tri-X 400',
            'category' => 'Portrait',
            'tags' => ['film', 'commission'],
            'format' => '35mm',
            'fr' => [
                'slug' => 'silhouettes-fr',
                'title' => 'Silhouettes',
                'excerpt' => 'Des corps à contre-jour, réduits à un contour. Ce qui reste d’un portrait quand on retire le visage.',
                'content' => "<p>Un portrait sans visage est-il encore un portrait ? La série est née d’une contrainte de commande — un client qui ne voulait personne d’identifiable — et s’est poursuivie bien après la livraison.</p>\n<p>Chaque image est une exposition unique. Aucun contour n’a été retouché.</p>",
                'location' => 'Atelier, Strasbourg',
            ],
        ],
        'winter' => [
            'title' => 'Winter',
            'excerpt' => 'The Vosges under snow, where the landscape loses its mid-tones and keeps only two values.',
            'content' => "<p>Snow does to a landscape what black and white does to a photograph: it removes everything that is not structure. A single tree in a snowed field stops being a tree and becomes a stroke.</p>\n<p>Made over three winters, always in the same place.</p>",
            'client' => 'Self-initiated',
            'year' => 2022,
            'location' => 'Vosges',
            'camera' => 'Mamiya 7 — Fuji Acros 100',
            'category' => 'Landscape',
            'tags' => ['film', 'self-initiated'],
            'format' => 'medium',
            'prints' => true,
            'fr' => [
                'slug' => 'hiver',
                'title' => 'Hiver',
                'excerpt' => 'Les Vosges sous la neige, quand le paysage perd ses demi-teintes et ne garde que deux valeurs.',
                'content' => "<p>La neige fait au paysage ce que le noir et blanc fait à la photographie : elle retire tout ce qui n’est pas structure. Un arbre seul dans un champ enneigé cesse d’être un arbre et devient un trait.</p>\n<p>Réalisée sur trois hivers, toujours au même endroit.</p>",
                'client' => 'Projet personnel',
            ],
        ],
        'objects' => [
            'title' => 'Objects',
            'excerpt' => 'Contemporary still life: whatever is lying on the table, lit as though it were a subject.',
            'content' => '<p>A publishing commission that asked for “neutral” images to sit alongside a text. The brief said: nothing that tells a story. It turned out to be impossible to honour.</p>',
            'client' => 'Grille Editions',
            'year' => 2024,
            'location' => 'Studio, Strasbourg',
            'camera' => 'Digital — 100 mm macro',
            'category' => 'Still life',
            'tags' => ['digital', 'commission'],
            'format' => 'digital',
            'credits' => "Set design: Clara Weiss\nAssistant: Hugo Martin",
            'fr' => [
                'slug' => 'objets',
                'title' => 'Objets',
                'excerpt' => 'Nature morte contemporaine : ce qui traîne sur la table, éclairé comme s’il s’agissait d’un sujet.',
                'content' => '<p>Une commande d’éditeur qui demandait des images « neutres » pour accompagner un texte. Le brief disait : rien qui raconte une histoire. Il s’est révélé impossible à respecter.</p>',
                'location' => 'Atelier, Strasbourg',
                'camera' => 'Numérique — macro 100 mm',
                'credits' => "Décor : Clara Weiss\nAssistant : Hugo Martin",
            ],
        ],
        'osaka' => [
            'title' => 'Osaka',
            'excerpt' => 'Three weeks walking a city whose signs I could not read.',
            'content' => "<p>Not understanding a city's language is the best way to see its shape. With the text gone you are left looking at surfaces, at floors, at the way light falls between two buildings.</p>",
            'client' => 'Self-initiated',
            'year' => 2023,
            'location' => 'Osaka, Japan',
            'camera' => 'Leica M6 — Kodak Tri-X 400',
            'category' => 'Documentary',
            'tags' => ['film', 'self-initiated'],
            'format' => '35mm',
            'fr' => [
                'slug' => 'osaka-fr',
                'title' => 'Osaka',
                'excerpt' => 'Trois semaines à arpenter une ville dont je ne savais pas lire les enseignes.',
                'content' => '<p>Ne pas comprendre la langue d’une ville est le meilleur moyen d’en voir la forme. Une fois le texte disparu, on regarde les surfaces, les sols, la façon dont la lumière tombe entre deux immeubles.</p>',
                'client' => 'Projet personnel',
                'location' => 'Osaka, Japon',
            ],
        ],
        'editions' => [
            'title' => 'Editions',
            'excerpt' => 'Commissioned work for independent publishers: books, journals, stationery.',
            'content' => '<p>Photographing printed paper means solving one simple, tedious problem: the white of the paper is never the white of the backdrop. The series documents a method as much as a set of objects.</p><p>The film below stands in for a making-of: Big Buck Bunny, by the Blender Foundation, under CC BY 3.0.</p>',
            'client' => 'Water Journal, Grille Editions',
            'year' => 2025,
            'location' => 'Studio, Strasbourg',
            'camera' => 'Digital — copy stand',
            'category' => 'Still life',
            'tags' => ['digital', 'commission'],
            'format' => 'digital',
            // A stand-in: Big Buck Bunny, by the Blender Foundation, under CC BY 3.0.
            'film' => 'https://www.youtube.com/watch?v=aqz-KE-bpKQ',
            'fr' => [
                'slug' => 'editions-fr',
                'title' => 'Éditions',
                'excerpt' => 'Des commandes pour des éditeurs indépendants : livres, revues, papeterie.',
                'content' => '<p>Photographier du papier imprimé, c’est résoudre un problème simple et fastidieux : le blanc du papier n’est jamais le blanc du fond. La série documente une méthode autant qu’un ensemble d’objets.</p><p>Le film ci-dessous tient lieu de making-of : Big Buck Bunny, de la Blender Foundation, sous licence CC BY 3.0.</p>',
                'location' => 'Atelier, Strasbourg',
                'camera' => 'Numérique — banc de reproduction',
            ],
        ],
    ];

    /** The French name of each series and tag. */
    private const array TERMS = [
        'project_category' => [
            'Architecture' => 'Architecture',
            'Portrait' => 'Portrait',
            'Landscape' => 'Paysage',
            'Still life' => 'Nature morte',
            'Documentary' => 'Documentaire',
        ],
        'project_tag' => [
            'film' => 'argentique',
            'self-initiated' => 'projet personnel',
            'commission' => 'commande',
            'digital' => 'numérique',
        ],
    ];

    /** Where a visitor asks for a print, on every project. */
    private const string PRINTS_EMAIL = 'prints@example.com';

    private const string PRINTS_PHONE = '+33 3 88 00 00 01';

    /**
     * The content of a project, then a paragraph bound to the `camera` meta through
     * core's `core/post-meta` source, after a label in the language of the project.
     *
     * The value is stored once, as meta, and the page prints it twice: in the facts
     * beside the title, and here in the content, with no binding source of our own.
     */
    private const string CAMERA_BINDING = "%s\n<!-- wp:paragraph {\"className\":\"label\"} -->\n<p class=\"label\">%s</p>\n<!-- /wp:paragraph -->\n<!-- wp:paragraph {\"metadata\":{\"bindings\":{\"content\":{\"source\":\"core/post-meta\",\"args\":{\"key\":\"camera\"}}}}} -->\n<p></p>\n<!-- /wp:paragraph -->";

    /** The label before the camera, in each language. */
    private const array SHOT_ON = ['en' => 'Shot on', 'fr' => 'Photographié avec'];

    public function run(): void
    {
        $terms = [];

        foreach (self::TERMS as $taxonomy => $names) {
            foreach ($names as $english => $french) {
                $terms[$taxonomy][$english] = Translations::term(
                    $taxonomy,
                    sanitize_title($english),
                    $english,
                    $french,
                );
            }
        }

        $order = 0;

        foreach (self::PROJECTS as $slug => $project) {
            $gallery = Photographs::ofProject($slug);
            $french = [...$project, ...$project['fr']];
            $ids = [
                'en' => self::write($slug, $project, 'en', ++$order, $gallery),
                'fr' => self::write($french['slug'], $french, 'fr', $order, $gallery),
            ];

            Translations::posts($ids['en'], $ids['fr']);

            // After the language: Polylang keeps the terms of a post in its language.
            foreach ($ids as $language => $id) {
                wp_set_object_terms(
                    $id,
                    $terms['project_category'][$project['category']][$language],
                    'project_category',
                );
                wp_set_object_terms(
                    $id,
                    array_map(static fn(string $tag): int => $terms['project_tag'][$tag][$language], $project['tags']),
                    'project_tag',
                );
            }
        }
    }

    /**
     * One project in one language, with its gallery and its cover.
     *
     * @param array<string, mixed> $project
     * @param list<int> $gallery
     */
    private static function write(string $slug, array $project, string $language, int $order, array $gallery): int
    {
        $id = Upsert::post(
            'project',
            $slug,
            [
                'post_title' => $project['title'],
                'post_excerpt' => $project['excerpt'],
                'post_content' => sprintf(self::CAMERA_BINDING, $project['content'], self::SHOT_ON[$language]),
                // The same place in the curated sequence, in both languages.
                'menu_order' => $order,
            ],
            [
                'client' => $project['client'],
                'year' => $project['year'],
                'location' => $project['location'],
                'camera' => $project['camera'],
                'gallery' => $gallery,
                'film' => $project['film'] ?? '',
                'capture_format' => $project['format'],
                'credits' => $project['credits'] ?? '',
                // The checkbox stores `1` or nothing, as the meta box does.
                'prints' => $project['prints'] ?? false ? '1' : '',
                'prints_email' => self::PRINTS_EMAIL,
                'prints_phone' => self::PRINTS_PHONE,
            ],
        );

        if ($gallery !== []) {
            set_post_thumbnail($id, $gallery[0]);
        }

        return $id;
    }
}
