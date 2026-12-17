<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Run;

use InvalidArgumentException;
use Studiometa\Foehn\Contracts\Multilingual;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use WP_Term;

use function Studiometa\Foehn\multilingual;

/**
 * The terms that a run translates: the terms of the translated taxonomies, in the source language.
 *
 * The parents come before their children, so a translation finds the translation of its parent. The default category
 * and its translations are left out: Polylang makes one default category for each language.
 */
final readonly class TermSources
{
    /**
     * Taxonomies that are not content: the menus, the post formats and the link categories.
     */
    private const array IGNORED = ['nav_menu', 'post_format', 'link_category'];

    public function __construct(
        private TranslationConfig $config,
    ) {}

    /**
     * @param list<int>|null $ids Only these terms.
     *
     * @return list<WP_Term>
     *
     * @throws InvalidArgumentException When the taxonomy is not translated.
     */
    public function find(?string $taxonomy = null, ?array $ids = null): array
    {
        $multilingual = multilingual() ?? throw new InvalidArgumentException('No multilingual plugin is active.');

        if ($taxonomy !== null && !$multilingual->isTranslatedTaxonomy($taxonomy)) {
            throw new InvalidArgumentException(sprintf(
                'The taxonomy "%s" is not translated by the multilingual plugin.',
                $taxonomy,
            ));
        }

        $skipped = $this->defaultCategories($multilingual);
        $terms = [];

        foreach ($taxonomy !== null ? [$taxonomy] : $this->taxonomies($multilingual) as $name) {
            // @mago-expect analysis:possibly-invalid-argument
            $found = get_terms([
                'taxonomy' => $name,
                'hide_empty' => false,
                'orderby' => 'term_id',
                'order' => 'ASC',
                'lang' => '',
            ]);

            /** @var list<mixed> $list */
            $list = is_array($found) ? array_values($found) : [];

            foreach ($list as $term) {
                if (!$term instanceof WP_Term || $multilingual->language($term) !== $this->config->source) {
                    continue;
                }

                if (
                    in_array($term->term_id, $skipped, true)
                    || $ids !== null && !in_array($term->term_id, $ids, true)
                ) {
                    continue;
                }

                $terms[$term->term_id] = $term;
            }
        }

        return self::parentsFirst($terms);
    }

    /**
     * @return list<string>
     */
    private function taxonomies(Multilingual $multilingual): array
    {
        return array_values(array_filter(
            array_map(strval(...), get_taxonomies()),
            static fn(string $name): bool => (
                !in_array($name, self::IGNORED, true) && $multilingual->isTranslatedTaxonomy($name)
            ),
        ));
    }

    /**
     * The ids of the default category and of its translations.
     *
     * @return list<int>
     */
    private function defaultCategories(Multilingual $multilingual): array
    {
        $id = (int) get_option('default_category');
        $term = $id > 0 ? get_term($id, 'category') : null;

        return $term instanceof WP_Term ? array_values($multilingual->allTranslations($term)) : [];
    }

    /**
     * @param array<int, WP_Term> $terms
     *
     * @return list<WP_Term>
     */
    private static function parentsFirst(array $terms): array
    {
        $depths = [];

        foreach ($terms as $id => $term) {
            $depth = 0;

            // The limit stops a loop of parents.
            while ($term->parent > 0 && array_key_exists($term->parent, $terms) && $depth < 50) {
                $term = $terms[$term->parent];
                $depth++;
            }

            $depths[$id] = $depth;
        }

        $sorted = array_values($terms);

        usort($sorted, static fn(WP_Term $a, WP_Term $b): int => $depths[$a->term_id] <=> $depths[$b->term_id]);

        return $sorted;
    }
}
