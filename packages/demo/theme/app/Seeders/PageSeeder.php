<?php

declare(strict_types=1);

namespace Demo\Seeders;

use Demo\Patterns\CommissionPattern;
use Studiometa\Foehn\Attributes\AsSeeder;
use Studiometa\Foehn\Contracts\SeederInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Studiometa\Foehn\Seeders\Upsert;

/**
 * The Home, About, Journal and Legal pages in English and in French, and a draft
 * with accessibility issues, in English only.
 *
 * No "Projects" page: the post type archive at /projects/ is the listing, and a page
 * with that title would take the URL from it through WordPress's canonical redirect.
 */
#[AsSeeder(order: 30, description: 'The Home, About, Journal and Legal pages, and a draft with accessibility issues')]
final readonly class PageSeeder implements SeederInterface
{
    /**
     * The slug and title of each page, in each language.
     *
     * Journal is "Carnet" in French: a French "journal" page would need the slug
     * `journal-fr`, because the English page has `journal`.
     */
    private const array PAGES = [
        'home' => ['en' => 'Home', 'fr' => ['accueil', 'Accueil']],
        'about' => ['en' => 'About', 'fr' => ['a-propos', 'À propos']],
        // The posts page, set in SettingsSeeder: the journal lists here.
        'journal' => ['en' => 'Journal', 'fr' => ['carnet', 'Carnet']],
        // The Legal menu links here.
        'legal' => ['en' => 'Legal', 'fr' => ['mentions-legales', 'Mentions légales']],
    ];

    /** The text of the About page, in each language. */
    private const array ABOUT = [
        'en' => [
            'locale' => 'en_US',
            'title' => 'About',
            'excerpt' => 'Independent photographer, Strasbourg. Architecture, portraiture and still life, mostly on black and white film.',
            'cta' => ['See the work', '/projects/'],
            'intro' => [
                'I have been photographing since 2016, first for architects, now mostly for publishers and institutions. My personal work and my commissioned work look much the same: same equipment, same light, same refusal of colour.',
                'Black and white is not nostalgia. It is a way of removing a variable — the colour of a wall, the colour of a sky — so that only structure and light are left. On a building site or in a studio it comes down to the same question: where is the line, and where is the light coming from?',
            ],
            'services' => [
                'Services',
                'Architectural reportage, editorial portraiture, still life and artwork reproduction. Prints available on request, in numbered limited editions.',
            ],
            'paper' => 'baryta',
            'clients' => [
                'Selected clients',
                'Water Journal, Grille Editions, Contrejour Review, and several architecture practices across the Rhine valley.',
            ],
            'open' => 'Open studio on the first Saturday of each month, by appointment.',
            'retrospective' => 'The retrospective opens at the studio on 1 January 2099.',
            'faq' => [
                'What does a commission cost?' => 'A day rate for architecture and editorial work, a per-image rate for still life and reproduction. Both include a first selection and one round of edits; usage rights are quoted separately because they depend on where the images run.',
                'Do you shoot in colour?' => 'Yes, when the brief asks for it. The personal work is black and white because removing colour removes a variable, not because colour is worse — a commission that needs it gets it.',
                'How long until I see the images?' => 'A contact sheet within a week of the shoot, final files two weeks after selection. Film adds a few days for processing, which is worth saying out loud before a deadline is agreed rather than after.',
                'Are prints available?' => 'From any series, in numbered editions of fifteen, printed on baryta paper at 40x50 cm. Larger formats on request.',
            ],
        ],
        'fr' => [
            'locale' => 'fr_FR',
            'title' => 'À propos',
            'excerpt' => 'Photographe indépendante, Strasbourg. Architecture, portrait et nature morte, surtout sur film noir et blanc.',
            'cta' => ['Voir le travail', '/fr/projects/'],
            'intro' => [
                'Je photographie depuis 2016, d’abord pour des architectes, aujourd’hui surtout pour des éditeurs et des institutions. Mon travail personnel et mes commandes se ressemblent beaucoup : le même matériel, la même lumière, le même refus de la couleur.',
                'Le noir et blanc n’est pas de la nostalgie. C’est une façon de retirer une variable — la couleur d’un mur, la couleur d’un ciel — pour ne garder que la structure et la lumière. Sur un chantier comme en studio, la question reste la même : où est la ligne, et d’où vient la lumière ?',
            ],
            'services' => [
                'Prestations',
                'Reportage d’architecture, portrait éditorial, nature morte et reproduction d’œuvres. Tirages sur demande, en éditions limitées et numérotées.',
            ],
            'paper' => 'baryté',
            'clients' => [
                'Quelques clients',
                'Water Journal, Grille Editions, Contrejour Review, et plusieurs agences d’architecture de la vallée du Rhin.',
            ],
            'open' => 'Atelier ouvert le premier samedi de chaque mois, sur rendez-vous.',
            'retrospective' => 'La rétrospective ouvre à l’atelier le 1er janvier 2099.',
            'faq' => [
                'Combien coûte une commande ?' => 'Un tarif à la journée pour l’architecture et l’éditorial, un tarif à l’image pour la nature morte et la reproduction. Les deux comprennent une première sélection et une série de retouches ; les droits d’usage sont chiffrés à part, car ils dépendent de la diffusion des images.',
                'Photographiez-vous en couleur ?' => 'Oui, quand la commande le demande. Le travail personnel est en noir et blanc parce que retirer la couleur retire une variable, pas parce que la couleur serait moins bonne — une commande qui en a besoin l’obtient.',
                'Quand verrai-je les images ?' => 'Une planche contact dans la semaine qui suit la prise de vue, les fichiers définitifs deux semaines après la sélection. L’argentique ajoute quelques jours de développement, et mieux vaut le dire avant de fixer une échéance qu’après.',
                'Des tirages sont-ils disponibles ?' => 'Pour toutes les séries, en éditions numérotées de quinze exemplaires, tirées sur papier baryté au format 40x50 cm. Formats plus grands sur demande.',
            ],
        ],
    ];

    /**
     * A demo has no real publisher, so the Legal page says what a legal notice holds
     * and gives example values only.
     */
    private const array LEGAL = [
        'en' => "<p>This site is a demonstration of the Føhn framework. The photographer, the clients and the testimonials are invented.</p>\n<h2>Publisher</h2>\n<p>Føhn demo, studio@foehn.test.</p>\n<h2>Photographs</h2>\n<p>The photographs come from Unsplash and are published under the Unsplash licence. Each one is credited to its author under the image.</p>\n<h2>Personal data</h2>\n<p>The site sets no tracking cookie and keeps no visitor data.</p>",
        'fr' => "<p>Ce site est une démonstration du framework Føhn. La photographe, les clients et les témoignages sont inventés.</p>\n<h2>Éditeur</h2>\n<p>Démo Føhn, studio@foehn.test.</p>\n<h2>Photographies</h2>\n<p>Les photographies proviennent d’Unsplash et sont publiées sous la licence Unsplash. Chacune est créditée à son auteur sous l’image.</p>\n<h2>Données personnelles</h2>\n<p>Le site ne dépose aucun cookie de suivi et ne conserve aucune donnée sur ses visiteurs.</p>",
    ];

    public function __construct(
        private ViewEngineInterface $view,
        private CommissionPattern $commission,
    ) {}

    public function run(): void
    {
        // The sample page `wp core install` writes is not part of the site.
        $sample = get_page_by_path('sample-page');

        if ($sample !== null) {
            wp_delete_post($sample->ID, true);
        }

        $studio = Photographs::ofProject('_studio');

        foreach (self::PAGES as $slug => ['en' => $title, 'fr' => [$frenchSlug, $frenchTitle]]) {
            $english = Upsert::post('page', $slug, ['post_title' => $title, ...$this->content($slug, 'en', $studio)]);
            $french = Upsert::post('page', $frenchSlug, [
                'post_title' => $frenchTitle,
                ...$this->content($slug, 'fr', $studio),
            ]);

            Translations::posts($english, $french);

            if ($slug === 'about' && $studio !== []) {
                set_post_thumbnail($english, $studio[0]);
                set_post_thumbnail($french, $studio[0]);
            }
        }

        // A draft, so the site stays as it is. Its Publish button opens the
        // Accessibility panel of the pre-publish checks, which refuse to publish it.
        $draft = Upsert::post('page', 'accessibility-draft', [
            'post_title' => 'Accessibility draft',
            'post_status' => 'draft',
            'post_content' => self::accessibilityDraftContent($studio[1] ?? null),
        ]);
        // In English only. WP-CLI has no current language to give it.
        pll_set_post_language($draft, 'en');
    }

    /**
     * The content and excerpt of a page in a language. Home and Journal are listings,
     * with no content of their own.
     *
     * @param list<int> $studio
     * @return array{post_content: string, post_excerpt?: string}
     */
    private function content(string $slug, string $language, array $studio): array
    {
        return match ($slug) {
            'about' => [
                'post_excerpt' => self::ABOUT[$language]['excerpt'],
                'post_content' => $this->aboutContent($language, $studio[1] ?? null),
            ],
            'legal' => ['post_content' => self::LEGAL[$language]],
            default => ['post_content' => ''],
        };
    }

    /**
     * The About page as blocks: what the theme's blocks, its binding and its pattern
     * look like on a page an editor wrote.
     *
     * A hero with the studio photograph, a paragraph bound to `theme/reading-time`,
     * the copy in core blocks, two paragraphs set in the "Schedule" panel, the
     * `theme/commission` pattern as the editor inserts it, and the `theme/faq`
     * block, which also gives the page its `FAQPage` JSON-LD.
     */
    private function aboutContent(string $language, ?int $background): string
    {
        $text = self::ABOUT[$language];

        $hero = BlockMarkup::block('theme/hero', [
            'title' => $text['title'],
            'subtitle' => $text['excerpt'],
            'backgroundId' => $background,
            'height' => 'small',
            'ctaLabel' => $text['cta'][0],
            'ctaUrl' => $text['cta'][1],
        ]);

        $readingTime = BlockMarkup::block(
            'paragraph',
            ['className' => 'label', 'metadata' => ['bindings' => ['content' => ['source' => 'theme/reading-time']]]],
            '<p class="label"></p>',
        );

        $copy = [
            ...array_map(BlockMarkup::paragraph(...), $text['intro']),
            BlockMarkup::block('heading', ['level' => 2], "<h2 class=\"wp-block-heading\">{$text['services'][0]}</h2>"),
            BlockMarkup::paragraph($text['services'][1]),
            // The theme's #[AsShortcode], in the block editor's own shortcode block.
            BlockMarkup::block('shortcode', [], "[edition size=\"15\" paper=\"{$text['paper']}\" format=\"40x50 cm\"]"),
            BlockMarkup::block('heading', ['level' => 2], "<h2 class=\"wp-block-heading\">{$text['clients'][0]}</h2>"),
            BlockMarkup::paragraph($text['clients'][1]),
            // Scheduled blocks: the first shows between its two dates, so a visitor
            // sees it now. The second shows only from a date in the future.
            BlockMarkup::block(
                'paragraph',
                ['visibleFrom' => '2026-01-01T09:00', 'visibleUntil' => '2099-01-01T09:00'],
                "<p>{$text['open']}</p>",
            ),
            BlockMarkup::block('paragraph', ['visibleFrom' => '2099-01-01T09:00'], "<p>{$text['retrospective']}</p>"),
        ];

        $questions = [];

        foreach ($text['faq'] as $question => $answer) {
            $questions[] = BlockMarkup::block('theme/faq-question', ['question' => $question, 'answer' => $answer]);
        }

        $faq = BlockMarkup::block('theme/faq', ['title' => 'Questions'], implode("\n", $questions));

        return implode("\n\n", [$hero, $readingTime, ...$copy, $this->pattern($text['locale']), $faq]);
    }

    /**
     * The `theme/commission` pattern as the editor inserts it, rendered in the locale
     * of the page. WordPress registered it once, in the locale of the request.
     *
     * Not switch_to_locale(): it refuses a locale that WordPress has no language pack
     * for. The theme's own translations are what the pattern needs.
     */
    private function pattern(string $locale): string
    {
        $translations = get_template_directory() . "/languages/{$locale}.mo";

        if (!is_file($translations)) {
            return $this->view->render('patterns/commission', $this->commission->compose());
        }

        unload_textdomain('demo-theme', true);
        load_textdomain('demo-theme', $translations, $locale);

        try {
            return $this->view->render('patterns/commission', $this->commission->compose());
        } finally {
            // WordPress loads the translations of the request again when it needs them.
            unload_textdomain('demo-theme', true);
        }
    }

    /**
     * Content that the pre-publish checks refuse: a hero at level 1 and a second
     * level 1 heading, a jump from h2 to h4, and an image with no alternative text.
     */
    private static function accessibilityDraftContent(?int $image): string
    {
        $blocks = [
            BlockMarkup::block('theme/hero', [
                'title' => 'Accessibility draft',
                'headingLevel' => 1,
                'height' => 'small',
            ]),
            BlockMarkup::paragraph(
                'This draft has accessibility issues on purpose. Click Publish: the Accessibility panel lists them, and the editor refuses to publish until they are fixed.',
            ),
            BlockMarkup::block('heading', ['level' => 1], '<h1 class="wp-block-heading">A second level 1 heading</h1>'),
            BlockMarkup::block('heading', ['level' => 2], '<h2 class="wp-block-heading">A level 2 heading</h2>'),
            BlockMarkup::block(
                'heading',
                ['level' => 4],
                '<h4 class="wp-block-heading">A level 4 heading after a level 2</h4>',
            ),
        ];

        if ($image !== null) {
            $src = (string) wp_get_attachment_url($image);

            $blocks[] = BlockMarkup::block(
                'image',
                ['id' => $image, 'sizeSlug' => 'large'],
                "<figure class=\"wp-block-image size-large\"><img src=\"{$src}\" alt=\"\" class=\"wp-image-{$image}\"/></figure>",
            );
        }

        return implode("\n\n", $blocks);
    }
}
