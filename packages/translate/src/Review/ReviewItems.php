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
 * The state of a post or a term is stored again on the way. A row of a post or a term also has the `source` id and
 * the `command` (`content` or `terms`) that translates it again.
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
     * @return list<array{type: string, language: string, id: int|string, title: string, review: string, edit: string, source: int, command: string}>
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
                        $post->ID,
                        'content',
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
     * @return list<array{type: string, language: string, id: int|string, title: string, review: string, edit: string, source: int, command: string}>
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
                        $term->term_id,
                        'terms',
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
     * @return list<array{type: string, language: string, id: int|string, title: string, review: string, edit: string, source: int, command: string}>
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
     * @return list<array{type: string, language: string, id: int|string, title: string, review: string, edit: string, source: int, command: string}>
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
     * The commands that translate again the posts and the terms that a person changed and whose source changed since,
     * one for each command and language.
     *
     * @param list<array{type: string, language: string, id: int|string, title: string, review: string, edit: string, source: int, command: string}> $rows
     *
     * @return list<string>
     */
    public static function hints(array $rows): array
    {
        $ids = [];

        foreach ($rows as $row) {
            if (!($row['review'] === Review::EditedOutdated->value && $row['command'] !== '')) {
                continue;
            }

            $ids[$row['command'] . ' --ids=%s --language=' . $row['language']][] = $row['source'];
        }

        $hints = [];

        foreach ($ids as $command => $sources) {
            $hints[] = sprintf('wp foehn-translate ' . $command . ' --retranslate', implode(',', $sources));
        }

        return $hints;
    }

    /**
     * The group of a row: `posts`, `terms`, `menus` or `options`.
     *
     * @param array{type: string, language: string, id: int|string, title: string, review: string, edit: string, source: int, command: string} $row
     */
    public static function group(array $row): string
    {
        return match ($row['type']) {
            'post' => 'posts',
            'menu' => 'menus',
            'string', 'setting' => 'options',
            default => 'terms',
        };
    }

    /**
     * The lines of the report of the rows, in groups: the posts, the terms, the menus and the options. Under a group
     * are the commands that translate its items again.
     *
     * @param list<array{type: string, language: string, id: int|string, title: string, review: string, edit: string, source: int, command: string}> $rows
     *
     * @return list<string>
     */
    public static function report(array $rows): array
    {
        $lines = [];

        foreach (['posts', 'terms', 'menus', 'options'] as $group) {
            $items = array_values(array_filter($rows, static fn(array $row): bool => self::group($row) === $group));

            if ($items === []) {
                continue;
            }

            $lines[] = '';
            $lines[] = sprintf('%s (%d)', ucfirst($group), count($items));

            foreach ($items as $item) {
                $lines[] = '  ' . self::line($item);
            }

            foreach (self::hints($items) as $hint) {
                $lines[] = '  To translate again with the edits of the person: ' . $hint;
            }
        }

        return $lines;
    }

    /**
     * A row on one line, with the edit link last so that it can wrap alone:
     * `de  post 89  "About"  edited and outdated  https://example.test/wp-admin/post.php?post=89&action=edit`.
     *
     * @param array{type: string, language: string, id: int|string, title: string, review: string, edit: string, source: int, command: string} $row
     */
    public static function line(array $row): string
    {
        $what = self::group($row) === 'options'
            ? 'option ' . $row['title']
            : $row['type'] . ' ' . $row['id'] . '  "' . $row['title'] . '"';

        return trim(implode('  ', [
            $row['language'],
            $what,
            Review::from($row['review'])->plain(),
            $row['edit'],
        ]));
    }

    /**
     * @return array{type: string, language: string, id: int|string, title: string, review: string, edit: string, source: int, command: string}
     */
    private function row(
        string $type,
        string $code,
        int|string $id,
        string $title,
        Review $review,
        string $edit,
        int $source = 0,
        string $command = '',
    ): array {
        return [
            'type' => $type,
            'language' => $code,
            'id' => $id,
            'title' => html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'review' => $review->value,
            'edit' => $edit,
            'source' => $source,
            'command' => $command,
        ];
    }
}
