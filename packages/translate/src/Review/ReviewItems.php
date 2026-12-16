<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Review;

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\MenuTranslator;
use Studiometa\Foehn\Translate\Content\Review;
use Studiometa\Foehn\Translate\Options\OptionsTranslator;
use WP_Post;
use WP_Term;

use function Studiometa\Foehn\multilingual;
use function Studiometa\Foehn\multilingualWriter;

/**
 * The translations that need a person, for `wp foehn-translate status --review`.
 *
 * A post or a term needs a person while it is a machine translation that nobody approved, or when a person
 * changed it and the source changed since. A menu or an option has no approval: it needs a person only when
 * a person changed it and the source changed since. Each row is
 * `type`, `language`, `id`, `title`, `review` and `edit` (the URL of the edit screen, or an empty string).
 * The state of a post or a term is stored again on the way.
 */
final readonly class ReviewItems
{
    public function __construct(
        private TranslationConfig $config,
        private Reviews $reviews,
    ) {}

    /**
     * @param array<string, TargetLanguage> $targets
     * @param list<WP_Post> $posts The posts in the source language.
     *
     * @return list<array{type: string, language: string, id: int|string, title: string, review: string, edit: string}>
     */
    public function posts(array $targets, array $posts): array
    {
        $multilingual = multilingual();
        $rows = [];

        foreach ($multilingual !== null ? $posts : [] as $post) {
            $translations = $multilingual?->allTranslations($post) ?? [];

            foreach (array_keys($targets) as $code) {
                $id = $translations[$code] ?? null;
                $review = $id !== null ? $this->reviews->refreshPost($id) : null;

                if ($id !== null && $review?->needsPerson() === true) {
                    $rows[] = $this->row(
                        'post',
                        $code,
                        $id,
                        get_the_title($id),
                        $review,
                        admin_url('post.php?post=' . $id . '&action=edit'),
                    );
                }
            }
        }

        return $rows;
    }

    /**
     * @param array<string, TargetLanguage> $targets
     * @param list<WP_Term> $terms The terms in the source language.
     *
     * @return list<array{type: string, language: string, id: int|string, title: string, review: string, edit: string}>
     */
    public function terms(array $targets, array $terms): array
    {
        $multilingual = multilingual();
        $rows = [];

        foreach ($multilingual !== null ? $terms : [] as $term) {
            $translations = $multilingual?->allTranslations($term) ?? [];

            foreach (array_keys($targets) as $code) {
                $id = $translations[$code] ?? null;
                $review = $id !== null ? $this->reviews->refreshTerm($id) : null;
                $translation = $id !== null ? get_term($id, $term->taxonomy) : null;

                if ($id !== null && $review?->needsPerson() === true && $translation instanceof WP_Term) {
                    $rows[] = $this->row(
                        $term->taxonomy,
                        $code,
                        $id,
                        $translation->name,
                        $review,
                        admin_url('term.php?taxonomy=' . $term->taxonomy . '&tag_ID=' . $id),
                    );
                }
            }
        }

        return $rows;
    }

    /**
     * @param array<string, TargetLanguage> $targets
     * @param list<string> $locations
     *
     * @return list<array{type: string, language: string, id: int|string, title: string, review: string, edit: string}>
     */
    public function menus(array $targets, array $locations): array
    {
        $multilingual = multilingual();
        $writer = multilingualWriter();
        $rows = [];

        if ($multilingual === null || $writer === null) {
            return [];
        }

        $translator = new MenuTranslator($multilingual, $writer, $this->config->source);

        foreach ($locations as $location) {
            foreach (array_keys($targets) as $code) {
                $menu = $translator->editedOutdated($location, $code);

                if ($menu !== null) {
                    $rows[] = $this->row(
                        'menu',
                        $code,
                        $menu->term_id,
                        $menu->name,
                        Review::EditedOutdated,
                        admin_url('nav-menus.php?action=edit&menu=' . $menu->term_id),
                    );
                }
            }
        }

        return $rows;
    }

    /**
     * @param array<string, TargetLanguage> $targets
     * @param list<string> $keys The keys of the options to translate.
     *
     * @return list<array{type: string, language: string, id: int|string, title: string, review: string, edit: string}>
     */
    public function options(array $targets, array $keys): array
    {
        $translator = new OptionsTranslator();
        $rows = [];

        foreach ($keys as $key) {
            foreach (array_keys($targets) as $code) {
                if (!$translator->editedOutdated($key, $code)) {
                    continue;
                }

                $rows[] = $this->row(
                    OptionsTranslator::kind($key),
                    $code,
                    $key,
                    $translator->label($key),
                    Review::EditedOutdated,
                    '',
                );
            }
        }

        return $rows;
    }

    /**
     * @return array{type: string, language: string, id: int|string, title: string, review: string, edit: string}
     */
    private function row(string $type, string $code, int|string $id, string $title, Review $review, string $edit): array
    {
        return [
            'type' => $type,
            'language' => $code,
            'id' => $id,
            'title' => html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'review' => $review->value,
            'edit' => $edit,
        ];
    }
}
