<?php

declare(strict_types=1);

namespace Demo\Seeders;

use Studiometa\Foehn\Attributes\AsSeeder;
use Studiometa\Foehn\Contracts\SeederInterface;
use Studiometa\Foehn\Seeders\Upsert;

/**
 * The venues of the place locator, with their types, regions and opening hours, in
 * English and in French.
 *
 * One venue has no coordinates: it is listed nowhere, because the search only reads
 * places it can locate, and it is never put at [0, 0].
 */
#[AsSeeder(order: 45, description: 'Nine venues for the place locator')]
final class PlaceSeeder implements SeederInterface
{
    /** The English and French name of each type and region, by English slug. */
    private const array TYPES = [
        'gallery' => ['Gallery', 'Galerie'],
        'bookshop' => ['Bookshop', 'Librairie'],
        'museum' => ['Museum', 'Musée'],
    ];

    private const array REGIONS = [
        'ile-de-france' => ['Île-de-France', 'Île-de-France'],
        'auvergne-rhone-alpes' => ['Auvergne-Rhône-Alpes', 'Auvergne-Rhône-Alpes'],
        'provence' => ['Provence', 'Provence'],
        'abroad' => ['Abroad', 'Étranger'],
    ];

    private const array VENUES = [
        'galerie-du-jour' => [
            'Galerie du Jour',
            48.8606,
            2.3376,
            '44 rue Quincampoix',
            '75004',
            'Paris',
            'France',
            'gallery',
            'ile-de-france',
            'Tue–Sat, 11am–7pm',
        ],
        'librairie-des-quais' => [
            'Librairie des Quais',
            48.8530,
            2.3470,
            '12 quai Saint-Michel',
            '75005',
            'Paris',
            'France',
            'bookshop',
            'ile-de-france',
            'Mon–Sat, 10am–8pm',
        ],
        'maison-de-l-image' => [
            'Maison de l\'image',
            48.8049,
            2.1204,
            '3 rue de la Paroisse',
            '78000',
            'Versailles',
            'France',
            'museum',
            'ile-de-france',
            'Wed–Sun, 10am–6pm',
        ],
        'halle-aux-photographies' => [
            'Halle aux photographies',
            45.7640,
            4.8357,
            '20 place des Terreaux',
            '69001',
            'Lyon',
            'France',
            'gallery',
            'auvergne-rhone-alpes',
            'Wed–Sun, 2pm–7pm',
        ],
        'librairie-croix-rousse' => [
            'Librairie de la Croix-Rousse',
            45.7746,
            4.8320,
            '8 boulevard de la Croix-Rousse',
            '69004',
            'Lyon',
            'France',
            'bookshop',
            'auvergne-rhone-alpes',
            'Tue–Sat, 10am–7pm',
        ],
        'musee-de-grenoble-photo' => [
            'Cabinet photographique',
            45.1940,
            5.7323,
            '5 place de Lavalette',
            '38000',
            'Grenoble',
            'France',
            'museum',
            'auvergne-rhone-alpes',
            'Wed–Mon, 10am–6:30pm',
        ],
        'atelier-arles' => [
            'Atelier d\'Arles',
            43.6766,
            4.6278,
            '16 rue du Docteur Fanton',
            '13200',
            'Arles',
            'France',
            'gallery',
            'provence',
            'Every day in summer, 10am–7pm',
        ],
        'fotobuch-berlin' => [
            'Fotobuch Berlin',
            52.5296,
            13.4019,
            'Torstraße 109',
            '10119',
            'Berlin',
            'Germany',
            'bookshop',
            'abroad',
            'Mon–Sat, 11am–7pm',
        ],
        'online-shop' => ['Online print shop', null, null, '', '', '', '', 'bookshop', 'abroad', ''],
    ];

    /**
     * What changes in the French translation of each venue: the slug, the title, the
     * country and the opening hours. The other fields are the same.
     */
    private const array FRENCH = [
        'galerie-du-jour' => ['galerie-du-jour-fr', 'Galerie du Jour', 'France', 'Du mardi au samedi, 11 h – 19 h'],
        'librairie-des-quais' => [
            'librairie-des-quais-fr',
            'Librairie des Quais',
            'France',
            'Du lundi au samedi, 10 h – 20 h',
        ],
        'maison-de-l-image' => [
            'maison-de-l-image-fr',
            'Maison de l\'image',
            'France',
            'Du mercredi au dimanche, 10 h – 18 h',
        ],
        'halle-aux-photographies' => [
            'halle-aux-photographies-fr',
            'Halle aux photographies',
            'France',
            'Du mercredi au dimanche, 14 h – 19 h',
        ],
        'librairie-croix-rousse' => [
            'librairie-croix-rousse-fr',
            'Librairie de la Croix-Rousse',
            'France',
            'Du mardi au samedi, 10 h – 19 h',
        ],
        'musee-de-grenoble-photo' => [
            'musee-de-grenoble-photo-fr',
            'Cabinet photographique',
            'France',
            'Du mercredi au lundi, 10 h – 18 h 30',
        ],
        'atelier-arles' => ['atelier-arles-fr', 'Atelier d\'Arles', 'France', 'Tous les jours en été, 10 h – 19 h'],
        'fotobuch-berlin' => ['fotobuch-berlin-fr', 'Fotobuch Berlin', 'Allemagne', 'Du lundi au samedi, 11 h – 19 h'],
        'online-shop' => ['boutique-en-ligne', 'Boutique de tirages en ligne', '', ''],
    ];

    public function run(): void
    {
        $terms = [
            'place_type' => self::terms('place_type', self::TYPES),
            'venue_region' => self::terms('venue_region', self::REGIONS),
        ];

        foreach (self::VENUES as $slug => [
            $title,
            $latitude,
            $longitude,
            $street,
            $postalCode,
            $city,
            $country,
            $type,
            $region,
            $hours,
        ]) {
            [$frenchSlug, $frenchTitle, $frenchCountry, $frenchHours] = self::FRENCH[$slug];
            $location = [
                'latitude' => $latitude ?? '',
                'longitude' => $longitude ?? '',
                'street' => $street,
                'postal_code' => $postalCode,
                'city' => $city,
            ];

            $ids = [
                'en' => Upsert::post(
                    'place',
                    $slug,
                    [
                        'post_title' => $title,
                        'post_content' => sprintf('Prints from the series are shown at %s.', $title),
                    ],
                    [...$location, 'country' => $country, 'opening_hours' => $hours],
                ),
                'fr' => Upsert::post(
                    'place',
                    $frenchSlug,
                    [
                        'post_title' => $frenchTitle,
                        'post_content' => sprintf('%s présente des tirages des séries.', $frenchTitle),
                    ],
                    [...$location, 'country' => $frenchCountry, 'opening_hours' => $frenchHours],
                ),
            ];

            Translations::posts($ids['en'], $ids['fr']);

            // After the language: Polylang keeps the terms of a post in its language.
            foreach ($ids as $language => $id) {
                wp_set_object_terms($id, [$terms['place_type'][$type][$language]], 'place_type');
                wp_set_object_terms($id, [$terms['venue_region'][$region][$language]], 'venue_region');
            }
        }
    }

    /**
     * The term ids of a taxonomy and their French translations, by English slug.
     *
     * @param array<string, array{string, string}> $names
     * @return array<string, array{en: int, fr: int}>
     */
    private static function terms(string $taxonomy, array $names): array
    {
        $ids = [];

        foreach ($names as $slug => [$english, $french]) {
            $ids[$slug] = Translations::term($taxonomy, $slug, $english, $french);
        }

        return $ids;
    }
}
