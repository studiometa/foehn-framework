<?php

declare(strict_types=1);

namespace Demo\Seeders;

use RuntimeException;
use SensitiveParameter;
use Studiometa\Foehn\Attributes\AsSeeder;
use Studiometa\Foehn\Contracts\SeederInterface;
use Studiometa\Foehn\Seeders\Upsert;

/**
 * The journal: three posts in the Notes category, with tags, in English and in French.
 *
 * The posts are where the theme's content blocks are seen: the contact sheet, the
 * facts, related projects, the press kit, and a core image that ContentImageHooks
 * sizes through the transformer. They also give `wp foehn inspect templates` a URL
 * for the single, category and tag templates.
 *
 * The third post is protected by the password `foehn`, which the README gives, so
 * the password form can be tried on a seeded site. Its translation has the same one.
 *
 * Runs after ProjectSeeder, whose projects and their translations the
 * related-projects blocks link.
 */
#[AsSeeder(order: 35, description: 'Three journal posts, one of them password-protected')]
final class JournalSeeder implements SeederInterface
{
    /** The password of the protected post. The README gives it. */
    // @mago-expect lint:no-literal-password
    public const string PASSWORD = 'foehn';

    public function run(): void
    {
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        // The sample post `wp core install` writes is not part of the journal.
        $sample = get_page_by_path('hello-world', OBJECT, 'post');

        if ($sample !== null) {
            wp_delete_post($sample->ID, true);
        }

        $corridors = Photographs::ofProject('corridors');
        $editions = Photographs::ofProject('editions');
        $pressKit = $this->pressKit();

        // The categories and tags of the journal, in English and in French.
        $terms = [
            'category' => ['notes' => Translations::term('category', 'notes', 'Notes', 'Notes')],
            'post_tag' => [
                'film' => Translations::term('post_tag', 'film', 'film', 'argentique'),
                'architecture' => Translations::term('post_tag', 'architecture', 'architecture', 'architecture'),
                'publishing' => Translations::term('post_tag', 'publishing', 'publishing', 'édition'),
            ],
        ];

        $this->post(
            $terms,
            ['film', 'architecture'],
            [
                'notes-on-corridors',
                'Notes on Corridors',
                implode("\n\n", [
                    BlockMarkup::paragraph(
                        'Corridors took six months and about four hundred frames. These are the ones that did not make the series, and the reasons why.',
                    ),
                    BlockMarkup::block('theme/contact-sheet', [
                        'imageIds' => array_slice($corridors, 0, 5),
                        'caption' => 'Contact sheet, Corridors, 2024',
                    ]),
                    BlockMarkup::paragraph(
                        'Every frame was made with the light that was there. The rules for the series fit in a few lines:',
                    ),
                    BlockMarkup::block('theme/facts', [], implode("\n", [
                        BlockMarkup::block('theme/fact', ['label' => 'Camera', 'value' => 'Hasselblad 500C/M']),
                        BlockMarkup::block('theme/fact', [
                            'label' => 'Film',
                            'value' => 'Ilford HP5+, pushed one stop',
                        ]),
                        BlockMarkup::block('theme/fact', ['label' => 'Light', 'value' => 'Available light only']),
                    ])),
                    self::fieldNote(
                        'The best frame of the series is not here: the negative was scratched in the tank.',
                    ),
                    self::image($corridors[5] ?? $corridors[0] ?? null),
                    BlockMarkup::block('theme/related-projects', [
                        'projectIds' => self::projectIds(['corridors', 'osaka']),
                        'title' => 'The series these notes are about',
                    ]),
                ]),
            ],
            [
                'notes-sur-couloirs',
                'Notes sur Couloirs',
                implode("\n\n", [
                    BlockMarkup::paragraph(
                        'Couloirs a demandé six mois et environ quatre cents vues. Voici celles qui ne sont pas entrées dans la série, et pourquoi.',
                    ),
                    BlockMarkup::block('theme/contact-sheet', [
                        'imageIds' => array_slice($corridors, 0, 5),
                        'caption' => 'Planche contact, Couloirs, 2024',
                    ]),
                    BlockMarkup::paragraph(
                        'Chaque image a été faite avec la lumière qui était là. Les règles de la série tiennent en quelques lignes :',
                    ),
                    BlockMarkup::block('theme/facts', [], implode("\n", [
                        BlockMarkup::block('theme/fact', ['label' => 'Appareil', 'value' => 'Hasselblad 500C/M']),
                        BlockMarkup::block('theme/fact', [
                            'label' => 'Film',
                            'value' => 'Ilford HP5+, poussé d’un diaphragme',
                        ]),
                        BlockMarkup::block('theme/fact', [
                            'label' => 'Lumière',
                            'value' => 'Lumière naturelle uniquement',
                        ]),
                    ])),
                    self::fieldNote(
                        'La meilleure image de la série n’est pas ici : le négatif a été rayé dans la cuve.',
                    ),
                    self::image($corridors[5] ?? $corridors[0] ?? null),
                    BlockMarkup::block('theme/related-projects', [
                        'projectIds' => self::projectIds(['corridors', 'osaka'], 'fr'),
                        'title' => 'Les séries dont parlent ces notes',
                    ]),
                ]),
            ],
        );

        $this->post(
            $terms,
            ['publishing'],
            [
                'editions-press-kit',
                'A press kit for Editions',
                implode("\n\n", [
                    BlockMarkup::paragraph(
                        'Editions is in two bookshops this spring. For the people who write about it, the press kit has the texts, the credits and the conditions of use of the images.',
                    ),
                    BlockMarkup::block('theme/press-kit', [
                        'fileId' => $pressKit,
                        'label' => 'Download the Editions press kit',
                    ]),
                    self::image($editions[0] ?? null),
                    BlockMarkup::block('theme/related-projects', ['projectIds' => self::projectIds([
                        'editions',
                        'objects',
                    ])]),
                ]),
            ],
            [
                'dossier-de-presse-editions',
                'Un dossier de presse pour Éditions',
                implode("\n\n", [
                    BlockMarkup::paragraph(
                        'Éditions est dans deux librairies ce printemps. Pour celles et ceux qui écrivent à son sujet, le dossier de presse rassemble les textes, les crédits et les conditions d’utilisation des images.',
                    ),
                    BlockMarkup::block('theme/press-kit', [
                        'fileId' => $pressKit,
                        'label' => 'Télécharger le dossier de presse d’Éditions',
                    ]),
                    self::image($editions[0] ?? null),
                    // The default title of the block is English.
                    BlockMarkup::block('theme/related-projects', [
                        'projectIds' => self::projectIds(['editions', 'objects'], 'fr'),
                        'title' => 'Projets liés',
                    ]),
                ]),
            ],
        );

        $this->post(
            $terms,
            ['film'],
            [
                'studio-contact-sheets',
                'Contact sheets for the studio',
                BlockMarkup::paragraph(
                    'The full contact sheets of the winter series, for the people who work on the prints. Ask the studio for the password.',
                ),
            ],
            [
                'planches-contact-atelier',
                'Planches contact pour l’atelier',
                BlockMarkup::paragraph(
                    'Les planches contact complètes de la série Hiver, pour celles et ceux qui travaillent sur les tirages. Demandez le mot de passe à l’atelier.',
                ),
            ],
            self::PASSWORD,
        );
    }

    /**
     * A journal post and its French translation, in the Notes category, with tags.
     *
     * @param array{category: array<string, array{en: int, fr: int}>, post_tag: array<string, array{en: int, fr: int}>} $terms
     * @param list<string> $tags
     * @param array{string, string, string} $english Slug, title and content
     * @param array{string, string, string} $french Slug, title and content
     */
    private function post(
        array $terms,
        array $tags,
        array $english,
        array $french,
        #[SensitiveParameter]
        string $password = '',
    ): void {
        $ids = [];

        foreach (['en' => $english, 'fr' => $french] as $language => [$slug, $title, $content]) {
            $ids[$language] = Upsert::post('post', $slug, [
                'post_title' => $title,
                'post_content' => $content,
                'post_password' => $password,
            ]);
        }

        Translations::posts($ids['en'], $ids['fr']);

        // After the language: Polylang keeps the terms of a post in its language.
        foreach ($ids as $language => $id) {
            wp_set_object_terms($id, $terms['category']['notes'][$language], 'category');
            wp_set_object_terms(
                $id,
                array_map(static fn(string $tag): int => $terms['post_tag'][$tag][$language], $tags),
                'post_tag',
            );
        }
    }

    /**
     * The press kit PDF, imported once and found again by its `demo_file` meta, which
     * database/restore-media.php also reads to put the file back.
     */
    private function pressKit(): int
    {
        $file = 'press-kit.pdf';
        $ids = get_posts([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'meta_key' => 'demo_file',
            'meta_value' => $file,
            'posts_per_page' => 1,
            'fields' => 'ids',
        ]);

        if ($ids !== []) {
            return (int) $ids[0];
        }

        $temporary = wp_tempnam($file);
        copy(Photographs::directory() . '/' . $file, $temporary);

        $id = media_handle_sideload(['name' => $file, 'tmp_name' => $temporary], 0, 'Editions press kit');

        if (is_wp_error($id)) {
            throw new RuntimeException("could not import {$file}: " . $id->get_error_message());
        }

        update_post_meta($id, 'demo_file', $file);

        return $id;
    }

    /**
     * The projects of English slugs, or their translations in French.
     *
     * @param list<string> $slugs
     * @return list<int>
     */
    private static function projectIds(array $slugs, string $language = 'en'): array
    {
        $ids = [];

        foreach ($slugs as $slug) {
            if ($language === 'fr') {
                $ids[] = Translations::french('project', $slug);

                continue;
            }

            $project = get_page_by_path($slug, OBJECT, 'project');

            if ($project === null) {
                throw new RuntimeException("the {$slug} project does not exist. Run ProjectSeeder first.");
            }

            $ids[] = $project->ID;
        }

        return $ids;
    }

    /**
     * A core image block, as the editor saves one: the `wp-image-<id>` class is what
     * lets WordPress, and ContentImageHooks, find the attachment behind the tag.
     */
    /**
     * A group with the field note style, as the "Field note" variation of
     * `Demo\Blocks\FieldNote` inserts it.
     */
    private static function fieldNote(string $text): string
    {
        return BlockMarkup::block(
            'group',
            ['tagName' => 'aside', 'className' => 'is-style-field-note'],
            '<aside class="wp-block-group is-style-field-note">' . BlockMarkup::paragraph($text) . '</aside>',
        );
    }

    private static function image(?int $id): string
    {
        if ($id === null) {
            return '';
        }

        $src = (string) wp_get_attachment_url($id);
        $alt = esc_attr((string) get_post_meta($id, '_wp_attachment_image_alt', true));

        return BlockMarkup::block(
            'image',
            ['id' => $id, 'sizeSlug' => 'large'],
            "<figure class=\"wp-block-image size-large\"><img src=\"{$src}\" alt=\"{$alt}\" class=\"wp-image-{$id}\"/></figure>",
        );
    }
}
