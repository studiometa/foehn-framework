<?php

declare(strict_types=1);

namespace Demo\Models;

use Studiometa\Foehn\Attributes\AsAdminColumn;
use Studiometa\Foehn\Attributes\AsAdminFilter;
use Studiometa\Foehn\Attributes\AsPostMeta;
use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Contracts\ConfiguresPostType;
use Studiometa\Foehn\Data\LinkData;
use Studiometa\Foehn\Models\Post;
use Studiometa\Foehn\PostTypes\PostTypeBuilder;
use Studiometa\Foehn\Translations\TranslationMode;
use Timber\Timber;
use WP_Query;

/**
 * A body of work — one series of photographs, shown on its own page.
 */
#[AsPostType(
    name: 'project',
    singular: 'Project',
    plural: 'Projects',
    public: true,
    hasArchive: true,
    showInRest: true,
    menuIcon: 'dashicons-camera-alt',
    supports: ['title', 'editor', 'thumbnail', 'excerpt', 'revisions', 'custom-fields'],
    taxonomies: ['project_category', 'project_tag'],
)]
// The accessors below read these keys. Declaring them gives each a REST schema,
// which makes it bindable through core's `core/post-meta` source — no custom
// binding required. The `custom-fields` support above puts the keys in the
// REST response, so the block editor can read and save them. The `control` of
// each key gives it a field in the "Fields" meta box of the edit screen, one for
// each control Føhn draws. `camera` has no control: a `core/post-meta` binding in
// the content of each project edits it, and a meta box field for the same key
// would write its old value back when the block editor saves.
//
// The `translation` of each key says how German (see translation.config.php) gets it. A key is
// translated when a visitor reads it as a sentence or as a place name. It is copied when it is a
// number, a link, a code, a name of a product or a name of a person. Polylang keeps a copied key
// the same as the English one, so a change of the English value reaches the translations.
// `wp foehn-translate config` writes theme/wpml-config.xml from these declarations.
#[AsPostMeta(
    key: 'client',
    type: 'string',
    description: 'Who commissioned the series',
    control: 'text',
    label: 'Client',
    // "Self-initiated" is text. The engine leaves the name of a company as it is.
    translation: TranslationMode::Translate,
)]
#[AsPostMeta(
    key: 'year',
    type: 'integer',
    description: 'Year the series was shot',
    control: 'number',
    label: 'Year',
    translation: TranslationMode::Copy,
)]
#[AsPostMeta(
    key: 'location',
    type: 'string',
    description: 'Where it was shot',
    control: 'text',
    label: 'Location',
    translation: TranslationMode::Translate,
)]
// A camera and a film stock are names of products, so the value is the same in each language.
#[AsPostMeta(
    key: 'camera',
    type: 'string',
    description: 'Camera body and film stock',
    translation: TranslationMode::Copy,
)]
// A key of the list of formats, and not a label.
#[AsPostMeta(
    key: 'capture_format',
    type: 'string',
    description: 'The format of the negatives or files',
    control: 'select',
    label: 'Format',
    options: self::FORMATS,
    translation: TranslationMode::Copy,
)]
// A YouTube or Vimeo URL.
#[AsPostMeta(
    key: 'film',
    type: 'string',
    description: 'YouTube or Vimeo URL of a film shown with the series',
    control: 'url',
    label: 'Film',
    translation: TranslationMode::Copy,
)]
// One person a line, with a role: "Prints: Atelier". The engine keeps the names.
#[AsPostMeta(
    key: 'credits',
    type: 'string',
    description: 'One person per line',
    control: 'textarea',
    label: 'Credits',
    translation: TranslationMode::Translate,
)]
#[AsPostMeta(
    key: 'prints',
    type: 'boolean',
    description: 'Prints of the series are for sale',
    control: 'checkbox',
    label: 'Prints',
    translation: TranslationMode::Copy,
)]
#[AsPostMeta(
    key: 'prints_email',
    type: 'string',
    description: 'Where to ask for a print',
    control: 'email',
    label: 'Prints email',
    translation: TranslationMode::Copy,
)]
#[AsPostMeta(
    key: 'prints_phone',
    type: 'string',
    description: 'Who to call for a print',
    control: 'tel',
    label: 'Prints phone',
    translation: TranslationMode::Copy,
)]
// The list of projects in the admin shows the year, the client and the number of
// photographs, and sorts by the first two. The year sorts as a number. The two
// dropdowns above the list filter it by format, and by whether a film goes with
// the series.
#[AsAdminColumn(key: 'year', label: 'Year', meta: 'year', sortable: true, numeric: true)]
#[AsAdminColumn(key: 'client', label: 'Client', meta: 'client', sortable: true)]
#[AsAdminColumn(key: 'photographs', label: 'Photographs', render: 'photographsColumn')]
#[AsAdminFilter(key: 'capture_format', label: 'All formats', options: self::FORMATS, meta: 'capture_format')]
#[AsAdminFilter(
    key: 'has_film',
    label: 'With or without a film',
    options: ['yes' => 'With a film', 'no' => 'Without a film'],
    query: 'filterByFilm',
)]
final class Project extends Post implements ConfiguresPostType
{
    /** The values of the `capture_format` select, as value => label. captureFormat() translates them. */
    public const array FORMATS = [
        '35mm' => '35 mm film',
        'medium' => 'Medium format film',
        'digital' => 'Digital',
    ];

    public static function configurePostType(PostTypeBuilder $builder): PostTypeBuilder
    {
        return $builder->setRewrite(['slug' => 'projects', 'with_front' => false])->setMenuPosition(5);
    }

    /**
     * The cell of the "Photographs" column in the admin list.
     */
    public static function photographsColumn(int $postId): string
    {
        $project = Timber::get_post($postId);

        return $project instanceof self ? (string) $project->photographCount() : '';
    }

    /**
     * Keep the projects with a film, or the projects without one, in the admin list.
     *
     * A project without a film has no `film` key, or an empty one.
     */
    public static function filterByFilm(WP_Query $query, string $value): void
    {
        $metaQuery = $query->get('meta_query');
        $metaQuery = is_array($metaQuery) ? $metaQuery : [];
        $metaQuery[] = $value === 'yes'
            ? ['key' => 'film', 'value' => '', 'compare' => '!=']
            : [
                'relation' => 'OR',
                ['key' => 'film', 'compare' => 'NOT EXISTS'],
                ['key' => 'film', 'value' => '', 'compare' => '='],
            ];

        $query->set('meta_query', $metaQuery);
    }

    public function client(): ?string
    {
        $client = $this->meta('client');

        return is_string($client) && $client !== '' ? $client : null;
    }

    public function year(): ?int
    {
        $year = $this->meta('year');

        return is_numeric($year) ? (int) $year : null;
    }

    public function location(): ?string
    {
        $location = $this->meta('location');

        return is_string($location) && $location !== '' ? $location : null;
    }

    public function camera(): ?string
    {
        $camera = $this->meta('camera');

        return is_string($camera) && $camera !== '' ? $camera : null;
    }

    /**
     * The URL of the film shown with the series, as an editor pastes it.
     *
     * Stored as the watch URL, not the embed URL: the template turns it into a
     * privacy-friendly embed with `video_embed()`, and a Vimeo URL works the same way.
     */
    public function film(): ?string
    {
        $film = $this->meta('film');

        return is_string($film) && $film !== '' ? $film : null;
    }

    /**
     * The format of the series, as the label the select shows, in the language of the page.
     *
     * Not `format()`: Timber\Post::format() is the WordPress post format.
     */
    public function captureFormat(): ?string
    {
        return match ($this->meta('capture_format')) {
            '35mm' => __('35 mm film', 'demo-theme'),
            'medium' => __('Medium format film', 'demo-theme'),
            'digital' => __('Digital', 'demo-theme'),
            default => null,
        };
    }

    /**
     * The people who worked on the series, one per line.
     */
    public function credits(): ?string
    {
        $credits = $this->meta('credits');

        return is_string($credits) && trim($credits) !== '' ? $credits : null;
    }

    /**
     * Whether prints of the series are for sale. The checkbox stores `1` or nothing.
     */
    public function prints(): bool
    {
        return (bool) $this->meta('prints');
    }

    public function printsEmail(): ?string
    {
        $email = $this->meta('prints_email');

        return is_string($email) && $email !== '' ? $email : null;
    }

    public function printsPhone(): ?string
    {
        $phone = $this->meta('prints_phone');

        return is_string($phone) && $phone !== '' ? $phone : null;
    }

    /**
     * The phone number for a `tel:` link: the digits and the `+` of the country code.
     */
    public function printsPhoneLink(): ?string
    {
        $phone = $this->printsPhone();

        return $phone !== null ? preg_replace('/[^\d+]/', '', $phone) : null;
    }

    /**
     * What the press said, from the ACF field group Demo\Fields\ProjectPressFields.
     *
     * Null when ACF is not active or the quote is empty, so the page prints nothing
     * rather than an empty quote.
     *
     * @return array{quote: string, source: string, link: ?LinkData, style: string}|null
     */
    public function press(): ?array
    {
        if (!function_exists('get_field')) {
            return null;
        }

        $quote = get_field('press_quote', $this->ID);

        if (!is_string($quote) || $quote === '') {
            return null;
        }

        $link = get_field('press_link', $this->ID);
        $link = is_array($link) ? $link : [];

        return [
            'quote' => $quote,
            'source' => (string) get_field('press_source', $this->ID),
            'link' => LinkData::fromAcf(is_array($link['link'] ?? null) ? $link['link'] : null),
            'style' => (string) ($link['style'] ?? 'link'),
        ];
    }

    /**
     * @return list<\Timber\Term>
     */
    public function projectTags(): array
    {
        /** @var list<\Timber\Term> */
        return $this->terms('project_tag');
    }

    /**
     * The facts listed beside the title, in the order the page prints them.
     *
     * Built here rather than in the template so the single page and the card agree
     * on what a project's metadata is. The labels are in the language of the page.
     *
     * @return array<string, string>
     */
    public function facts(): array
    {
        $facts = [
            __('Client', 'demo-theme') => $this->client(),
            __('Year', 'demo-theme') => $this->year() !== null ? (string) $this->year() : null,
            __('Location', 'demo-theme') => $this->location(),
            __('Shot on', 'demo-theme') => $this->camera(),
            __('Format', 'demo-theme') => $this->captureFormat(),
        ];

        return array_filter($facts, static fn(?string $value): bool => $value !== null);
    }

    /**
     * Every photograph in the series, the cover included.
     *
     * @return list<Photograph>
     */
    public function photographs(): array
    {
        $ids = get_post_meta($this->ID, 'gallery', true);

        if (!is_array($ids)) {
            return [];
        }

        $photographs = [];

        foreach ($ids as $id) {
            // Through the class map, so each one is a Photograph.
            $image = Timber::get_post((int) $id);

            if ($image instanceof Photograph) {
                $photographs[] = $image;
            }
        }

        return $photographs;
    }

    /**
     * How many photographs the series holds, which the index prints beside its title.
     */
    public function photographCount(): int
    {
        return count($this->photographs());
    }

    /**
     * @return list<\Timber\Term>
     */
    public function categories(): array
    {
        /** @var list<\Timber\Term> */
        return $this->terms('project_category');
    }
}
