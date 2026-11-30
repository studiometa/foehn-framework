<?php

declare(strict_types=1);

namespace Demo\Seeders;

use Studiometa\Foehn\Attributes\AsSeeder;
use Studiometa\Foehn\Contracts\SeederInterface;
use Studiometa\Foehn\Seeders\Upsert;

/**
 * Three testimonials, in English and in French.
 *
 * A French testimonial has the slug of the English one with `-fr`: the title is the
 * name of a company, the same in both languages.
 */
#[AsSeeder(order: 40, description: 'Three testimonials')]
final class TestimonialSeeder implements SeederInterface
{
    private const array TESTIMONIALS = [
        'water-journal' => [
            'title' => 'Water Journal',
            'content' => 'She shot four issues for us. The images hold together without ever repeating themselves, which is exactly what you ask of a series.',
            'author_name' => 'Anna Keller',
            'author_role' => 'Art director',
            'company' => 'Water Journal',
            'rating' => 5,
            'fr' => [
                'content' => 'Elle a photographié quatre numéros pour nous. Les images tiennent ensemble sans jamais se répéter, et c’est exactement ce qu’on attend d’une série.',
                'author_role' => 'Directrice artistique',
            ],
        ],
        'grille' => [
            'title' => 'Grille Editions',
            'content' => 'An impossible brief, met anyway. She argues with the constraints before the shoot, never after.',
            'author_name' => 'Paul Meyer',
            'author_role' => 'Publisher',
            'company' => 'Grille Editions',
            'rating' => 4,
            'fr' => [
                'content' => 'Un brief impossible, tenu malgré tout. Elle discute les contraintes avant la prise de vue, jamais après.',
                'author_role' => 'Éditeur',
            ],
        ],
        'contrejour' => [
            'title' => 'Contrejour Review',
            'content' => 'The faceless portrait became the cover of the issue. We had not commissioned it.',
            'author_name' => 'Léa Martin',
            'author_role' => 'Editor in chief',
            'company' => 'Contrejour Review',
            'rating' => 5,
            'fr' => [
                'content' => 'Le portrait sans visage est devenu la couverture du numéro. Nous ne l’avions pas commandé.',
                'author_role' => 'Rédactrice en chef',
            ],
        ],
    ];

    public function run(): void
    {
        foreach (self::TESTIMONIALS as $slug => $testimonial) {
            Translations::posts(
                self::write($slug, $testimonial),
                self::write($slug . '-fr', [...$testimonial, ...$testimonial['fr']]),
            );
        }
    }

    /**
     * @param array<string, mixed> $testimonial
     */
    private static function write(string $slug, array $testimonial): int
    {
        return Upsert::post(
            'testimonial',
            $slug,
            [
                'post_title' => $testimonial['title'],
                'post_content' => $testimonial['content'],
            ],
            [
                'author_name' => $testimonial['author_name'],
                'author_role' => $testimonial['author_role'],
                'company' => $testimonial['company'],
                'rating' => $testimonial['rating'],
            ],
        );
    }
}
