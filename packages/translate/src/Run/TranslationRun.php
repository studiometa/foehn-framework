<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Run;

use Closure;
use InvalidArgumentException;
use Studiometa\Foehn\Contracts\Multilingual;
use Studiometa\Foehn\Contracts\MultilingualWriter;
use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\BlockSegmenter;
use Studiometa\Foehn\Translate\Content\ContentTranslator;
use Studiometa\Foehn\Translate\Content\FoehnBlocks;
use Studiometa\Foehn\Translate\Content\MenuLocations;
use Studiometa\Foehn\Translate\Content\MenuTranslator;
use Studiometa\Foehn\Translate\Content\Outcome;
use Studiometa\Foehn\Translate\Content\PostContent;
use Studiometa\Foehn\Translate\Content\PostFields;
use Studiometa\Foehn\Translate\Content\SegmentTranslator;
use Studiometa\Foehn\Translate\Content\Status;
use Studiometa\Foehn\Translate\Content\TermTranslator;
use Studiometa\Foehn\Translate\Drivers\Translators;
use Studiometa\Foehn\Translate\Exceptions\IncompleteException;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Exceptions\UnavailableException;
use Studiometa\Foehn\Translate\Memory\KeptInSource;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Options\OptionsTranslator;
use Studiometa\Foehn\Translate\Strings\StringsRunner;
use Studiometa\Foehn\Translate\Wpml\DeclaredFields;
use WP_Post;
use WP_Term;

use function Studiometa\Foehn\multilingual;
use function Studiometa\Foehn\multilingualWriter;

/**
 * The work of `wp foehn-translate terms`, `content`, `status` and `run`, and of the daily job.
 *
 * Content needs Polylang, the only adapter that writes translations. With WPML the strings are
 * translated and the content is skipped. One run at a time translates content: a second run stops
 * at once ({@see RunLock}).
 */
final readonly class TranslationRun
{
    /**
     * Post types that are not content. The media are out of scope: a run does not translate attachments.
     */
    private const array IGNORED_POST_TYPES = ['attachment', 'revision', 'nav_menu_item'];

    public function __construct(
        private TranslationConfig $config,
        private Translators $translators,
        private FoehnBlocks $blocks,
        private ?DeclaredFields $declared = null,
    ) {}

    /**
     * Why the content cannot be translated on this site, or null when it can.
     */
    public function contentProblem(): ?string
    {
        if (multilingual() === null) {
            return 'No multilingual plugin is active. Translating content needs Polylang.';
        }

        if (multilingualWriter() === null) {
            return 'Translating content needs Polylang. The active multilingual plugin cannot write translations yet. The strings can still be translated.';
        }

        return null;
    }

    /**
     * The posts to translate: published, in the source language, of the translated post types.
     *
     * A post type that is not public counts, as long as the multilingual plugin translates it. The media are
     * not translated.
     *
     * @param list<int>|null $ids Only these posts.
     *
     * @return list<WP_Post>
     *
     * @throws InvalidArgumentException When the post type is not translated.
     */
    public function sources(?string $postType = null, ?array $ids = null): array
    {
        $multilingual = multilingual() ?? throw new InvalidArgumentException('No multilingual plugin is active.');

        if ($postType !== null && !$multilingual->isTranslatedPostType($postType)) {
            throw new InvalidArgumentException(sprintf(
                'The post type "%s" is not translated by the multilingual plugin.',
                $postType,
            ));
        }

        $types = $postType !== null
            ? [$postType]
            : array_values(array_filter(
                array_map(strval(...), get_post_types()),
                static fn(string $type): bool => (
                    !in_array($type, self::IGNORED_POST_TYPES, true) && $multilingual->isTranslatedPostType($type)
                ),
            ));

        if ($types === []) {
            return [];
        }

        $query = [
            'post_type' => $types,
            'post_status' => 'publish',
            'numberposts' => -1,
            'orderby' => 'ID',
            'order' => 'ASC',
            'lang' => $multilingual->queryLanguage(null),
            'suppress_filters' => false,
        ];

        if ($ids !== null) {
            $query['post__in'] = $ids;
        }

        $posts = [];

        // @mago-expect analysis:possibly-invalid-argument
        foreach (get_posts($query) as $post) {
            if (!($post instanceof WP_Post && $multilingual->language($post) === $this->config->source)) {
                continue;
            }

            $posts[] = $post;
        }

        return $posts;
    }

    /**
     * Translate posts into languages, within a budget.
     *
     * @param array<string, TargetLanguage> $targets
     * @param list<WP_Post> $posts
     * @param int $limit The most translations to write. 0 is no limit.
     * @param bool $retranslate Translate again the posts that a person edited: the memory learns the edit first,
     *        so the new translation keeps the text of the person for each segment that did not change.
     */
    public function content(
        array $targets,
        array $posts,
        int $limit,
        Budget $budget,
        Output $output,
        bool $retranslate = false,
    ): ContentReport {
        return (
            $this->locked(fn(): ContentReport => $this->translatePosts(
                $targets,
                $posts,
                $limit,
                $budget,
                $output,
                $retranslate,
            ), $output) ?? $this->lockedReport()
        );
    }

    /**
     * The terms to translate: the terms of the translated taxonomies, in the source language, the parents first.
     *
     * The default category is left out: Polylang makes one for each language.
     *
     * @param list<int>|null $ids Only these terms.
     *
     * @return list<WP_Term>
     *
     * @throws InvalidArgumentException When the taxonomy is not translated.
     */
    public function termSources(?string $taxonomy = null, ?array $ids = null): array
    {
        return new TermSources($this->config)->find($taxonomy, $ids);
    }

    /**
     * Translate terms into languages, within a budget.
     *
     * @param array<string, TargetLanguage> $targets
     * @param list<WP_Term> $terms
     * @param int $limit The most translations to write. 0 is no limit.
     * @param bool $retranslate Translate again the terms that a person edited. See {@see self::content()}.
     */
    public function terms(
        array $targets,
        array $terms,
        int $limit,
        Budget $budget,
        Output $output,
        bool $retranslate = false,
    ): ContentReport {
        return (
            $this->locked(fn(): ContentReport => $this->translateTerms(
                $targets,
                $terms,
                $limit,
                $budget,
                $output,
                $retranslate,
            ), $output) ?? $this->lockedReport()
        );
    }

    /**
     * The status of terms in each language.
     *
     * @param array<string, TargetLanguage> $targets
     * @param list<WP_Term> $terms
     *
     * @return array<string, array<string, array<string, list<int>>>> The term ids, by taxonomy, language code and status value.
     */
    public function termStatuses(array $targets, array $terms): array
    {
        $multilingual = multilingual() ?? throw new InvalidArgumentException('No multilingual plugin is active.');
        $translator = new TermTranslator($multilingual, null, PostFields::ofTerms($this->declared));
        $statuses = [];

        foreach ($terms as $term) {
            foreach ($targets as $code => $language) {
                $statuses[$term->taxonomy][$code] ??= array_fill_keys(array_column(Status::cases(), 'value'), []);
                $statuses[$term->taxonomy][$code][$translator->status($term, $language->code)->value][] =
                    $term->term_id;
            }
        }

        return $statuses;
    }

    /**
     * The options to translate: the strings of Polylang and the translatable settings of Føhn, as keys.
     *
     * @return list<string>
     */
    public function optionSources(): array
    {
        return new OptionsTranslator()->sources();
    }

    /**
     * Translate options into languages, within a budget.
     *
     * @param array<string, TargetLanguage> $targets
     * @param list<string> $keys The keys of {@see self::optionSources()}.
     * @param int $limit The most translations to write. 0 is no limit.
     */
    public function options(array $targets, array $keys, int $limit, Budget $budget, Output $output): ContentReport
    {
        return (
            $this->locked(fn(): ContentReport => $this->translateOptions(
                $targets,
                $keys,
                $limit,
                $budget,
                $output,
            ), $output) ?? $this->lockedReport()
        );
    }

    /**
     * The status of options in each language.
     *
     * @param array<string, TargetLanguage> $targets
     * @param list<string> $keys
     *
     * @return array<string, array<string, array<string, list<string>>>> The keys, by kind (`string` or `setting`), language code and status value.
     */
    public function optionStatuses(array $targets, array $keys): array
    {
        $translator = new OptionsTranslator();
        $statuses = [];

        foreach ($keys as $key) {
            foreach ($targets as $code => $language) {
                $kind = OptionsTranslator::kind($key);
                $statuses[$kind][$code] ??= array_fill_keys(array_column(Status::cases(), 'value'), []);
                $statuses[$kind][$code][$translator->status($key, $language->code)->value][] = $key;
            }
        }

        return $statuses;
    }

    /**
     * The theme locations that have a menu in the source language, whose menu a run translates.
     *
     * @return list<string>
     *
     * @throws InvalidArgumentException When Polylang is not active, or the location does not exist in the theme.
     */
    public function menuSources(?string $location = null): array
    {
        $translator = $this->menuTranslator();
        $registered = MenuLocations::all();

        if ($location !== null && !in_array($location, $registered, true)) {
            throw new InvalidArgumentException(sprintf(
                'The theme has no menu location "%s". Its locations: %s.',
                $location,
                $registered === [] ? 'none' : implode(', ', $registered),
            ));
        }

        return array_values(array_filter($location !== null ? [$location] : $registered, $translator->hasSource(...)));
    }

    /**
     * Translate the menus of theme locations into languages, within a budget.
     *
     * @param array<string, TargetLanguage> $targets
     * @param list<string> $locations
     * @param int $limit The most translations to write. 0 is no limit.
     */
    public function menus(array $targets, array $locations, int $limit, Budget $budget, Output $output): ContentReport
    {
        return (
            $this->locked(fn(): ContentReport => $this->translateMenus(
                $targets,
                $locations,
                $limit,
                $budget,
                $output,
            ), $output) ?? $this->lockedReport()
        );
    }

    /**
     * The status of the menus in each language.
     *
     * @param array<string, TargetLanguage> $targets
     * @param list<string> $locations
     *
     * @return array<string, array<string, Status>> The status, by location and language code.
     */
    public function menuStatuses(array $targets, array $locations): array
    {
        $translator = $this->menuTranslator();
        $statuses = [];

        foreach ($locations as $location) {
            foreach ($targets as $code => $language) {
                $statuses[$location][$code] = $translator->status($location, $language->code);
            }
        }

        return $statuses;
    }

    /**
     * The texts that stay in the source language, by language code: the translation of the engine failed the
     * checks, and nobody wrote a translation since.
     *
     * @param array<string, TargetLanguage> $targets
     *
     * @return array<string, list<array{source: string, translation: string, reason: string}>>
     */
    public function keptInSource(array $targets): array
    {
        $kept = new KeptInSource($this->config->memoryDirectory());
        $memory = new TranslationMemory($this->config->memoryDirectory());
        $found = [];

        foreach ($targets as $code => $language) {
            $found[$code] = $kept->pending($memory, $language->from(), $language->to());
        }

        return $found;
    }

    /**
     * Translate the strings, then the terms, then the options, then the content, then the menus, within one budget.
     *
     * @param array<string, TargetLanguage>|null $targets The languages to translate into. Null is all of them.
     *
     * @return ContentReport|null The report of the content, or null when the content was skipped.
     */
    public function run(Budget $budget, Output $output, ?array $targets = null): ?ContentReport
    {
        $targets ??= $this->config->targets();

        if ($targets === []) {
            $output->warning('TranslationConfig has no language: there is nothing to translate.');

            return null;
        }

        return $this->locked(
            function () use ($targets, $budget, $output): ?ContentReport {
                new StringsRunner($this->config, $this->translators)->run($targets, false, null, $budget, $output);

                $problem = $this->contentProblem();

                if ($problem !== null) {
                    $output->warning('Content skipped: ' . $problem);

                    return null;
                }

                // The terms come first, so that a new translation of a post gets the translated terms of its source.
                $report = $this->translateTerms($targets, $this->termSources(), 0, $budget, $output);
                $report->add($this->translateOptions($targets, $this->optionSources(), 0, $budget, $output));
                $report->add($this->translatePosts($targets, $this->sources(), 0, $budget, $output));

                // The menus come last: their items need the translated posts and terms.
                $report->add($this->translateMenus($targets, $this->menuSources(), 0, $budget, $output));

                return $report;
            },
            $output,
        );
    }

    /**
     * The status of posts in each language.
     *
     * @param array<string, TargetLanguage> $targets
     * @param list<WP_Post> $posts
     *
     * @return array<string, array<string, list<int>>> The post ids, by language code and status value.
     */
    public function statuses(array $targets, array $posts): array
    {
        $multilingual = multilingual() ?? throw new InvalidArgumentException('No multilingual plugin is active.');
        $translator = $this->translator($multilingual, null);
        $statuses = [];

        foreach ($targets as $code => $language) {
            $statuses[$code] = array_fill_keys(array_column(Status::cases(), 'value'), []);

            foreach ($posts as $post) {
                $statuses[$code][$translator->status($post, $language->code)->value][] = $post->ID;
            }
        }

        return $statuses;
    }

    /**
     * @param array<string, TargetLanguage> $targets
     * @param list<WP_Post> $posts
     */
    private function translatePosts(
        array $targets,
        array $posts,
        int $limit,
        Budget $budget,
        Output $output,
        bool $retranslate = false,
    ): ContentReport {
        $multilingual = multilingual() ?? throw new InvalidArgumentException('No multilingual plugin is active.');
        $translator = $this->translator($multilingual, multilingualWriter());

        return $this->translateItems(
            $targets,
            $posts,
            'post',
            static fn(WP_Post $post): int => $post->ID,
            static fn(
                WP_Post $post,
                TargetLanguage $language,
                SegmentTranslator $segments,
            ): Outcome => $translator->translate($post, $language, $segments, $retranslate),
            $limit,
            $budget,
            $output,
            static fn(WP_Post $post): string => ItemLabel::detail($post->post_title, $post->post_type),
            static fn(WP_Post $post, string $code): ?int => $multilingual->allTranslations($post)[$code] ?? null,
        );
    }

    /**
     * @param array<string, TargetLanguage> $targets
     * @param list<WP_Term> $terms
     */
    private function translateTerms(
        array $targets,
        array $terms,
        int $limit,
        Budget $budget,
        Output $output,
        bool $retranslate = false,
    ): ContentReport {
        $multilingual = multilingual() ?? throw new InvalidArgumentException('No multilingual plugin is active.');
        $translator = new TermTranslator($multilingual, multilingualWriter(), PostFields::ofTerms($this->declared));

        return $this->translateItems(
            $targets,
            $terms,
            'term',
            static fn(WP_Term $term): int => $term->term_id,
            static fn(
                WP_Term $term,
                TargetLanguage $language,
                SegmentTranslator $segments,
            ): Outcome => $translator->translate($term, $language, $segments, $retranslate),
            $limit,
            $budget,
            $output,
            static fn(WP_Term $term): string => ItemLabel::detail($term->name, $term->taxonomy),
            static fn(WP_Term $term, string $code): ?int => $multilingual->allTranslations($term)[$code] ?? null,
        );
    }

    /**
     * @param array<string, TargetLanguage> $targets
     * @param list<string> $keys
     */
    private function translateOptions(
        array $targets,
        array $keys,
        int $limit,
        Budget $budget,
        Output $output,
    ): ContentReport {
        $translator = new OptionsTranslator();

        return $this->translateItems(
            $targets,
            $keys,
            'option',
            $translator->label(...),
            $translator->translate(...),
            $limit,
            $budget,
            $output,
        );
    }

    /**
     * @param array<string, TargetLanguage> $targets
     * @param list<string> $locations
     */
    private function translateMenus(
        array $targets,
        array $locations,
        int $limit,
        Budget $budget,
        Output $output,
    ): ContentReport {
        $translator = $this->menuTranslator();

        return $this->translateItems(
            $targets,
            $locations,
            'menu',
            static fn(string $location): string => $location,
            static fn(
                string $location,
                TargetLanguage $language,
                SegmentTranslator $segments,
            ): Outcome => ItemNotes::menu($translator, $location, $language, $segments, $output),
            $limit,
            $budget,
            $output,
            static fn(string $location): string => ItemLabel::detail($translator->name($location)),
            static function (string $location, string $code) use ($translator): ?int {
                $id = $translator->menuId($location, $code);

                return $id > 0 ? $id : null;
            },
        );
    }

    private function menuTranslator(): MenuTranslator
    {
        $multilingual = multilingual() ?? throw new InvalidArgumentException('No multilingual plugin is active.');
        $writer = multilingualWriter() ?? throw new InvalidArgumentException(
            'Translating menus needs Polylang. The active multilingual plugin cannot write translations.',
        );

        return new MenuTranslator($multilingual, $writer, $this->config->source);
    }

    /**
     * @template T of WP_Post|WP_Term|string
     * @param array<string, TargetLanguage> $targets
     * @param list<T> $items
     * @param Closure(T): (int|string) $idOf
     * @param Closure(T, TargetLanguage, SegmentTranslator): Outcome $translate
     * @param (Closure(T): string)|null $detail What a person knows the item by, such as `"About" (page)`.
     * @param (Closure(T, string): (int|null))|null $targetOf The id of the translation of an item in a language.
     */
    private function translateItems(
        array $targets,
        array $items,
        string $label,
        Closure $idOf,
        Closure $translate,
        int $limit,
        Budget $budget,
        Output $output,
        ?Closure $detail = null,
        ?Closure $targetOf = null,
    ): ContentReport {
        $detail ??= static fn(mixed $item): string => '';
        $targetOf ??= static fn(mixed $item, string $code): ?int => null;
        $report = new ContentReport();
        $memory = new TranslationMemory($this->config->memoryDirectory());
        $kept = new KeptInSource($this->config->memoryDirectory());

        foreach ($targets as $language) {
            try {
                $segments = new SegmentTranslator(
                    $memory,
                    $this->translators->for($language),
                    $language,
                    $budget,
                    batchSize: $this->config->batchSize,
                    kept: $kept,
                );
            } catch (TranslatorException $exception) {
                $output->warning(sprintf('%s: failed: %s', $language->code, $exception->getMessage()));

                continue;
            }

            foreach ($items as $item) {
                if ($budget->expired() || $limit > 0 && $report->written() >= $limit) {
                    $report->stopped = true;
                    $output->warning(sprintf(
                        $budget->expired()
                            ? 'The time budget ended the run. Run the command again for the rest.'
                            : 'The limit of %d translations is reached. Run the command again for the rest.',
                        $limit,
                    ));

                    break 2;
                }

                $learned = $segments->harvest->learned;
                $unaligned = count($segments->harvest->unaligned);

                try {
                    $outcome = $translate($item, $language, $segments);
                } catch (IncompleteException $exception) {
                    $report->stopped = true;
                    $output->warning(sprintf(
                        '%s: stopped: %s Run the command again for the rest.',
                        $language->code,
                        $exception->getMessage(),
                    ));

                    break 2;
                } catch (UnavailableException $exception) {
                    $output->warning(sprintf('%s: skipped: %s', $language->code, $exception->getMessage()));

                    continue 2;
                } catch (TranslatorException $exception) {
                    $report->failed++;
                    $output->warning(sprintf(
                        '%s: %s failed: %s',
                        $language->code,
                        ItemLabel::name($label, $idOf($item), $detail($item)),
                        $exception->getMessage(),
                    ));

                    continue;
                }

                ItemLabel::noteHarvest(
                    $segments->harvest,
                    $learned,
                    $unaligned,
                    $language,
                    $label . ' ' . $idOf($item),
                    $output,
                );

                match ($outcome) {
                    Outcome::Created => $report->created++,
                    Outcome::Updated, Outcome::Completed => $report->updated++,
                    Outcome::UpToDate => $report->upToDate++,
                    Outcome::Edited => $report->edited++,
                    Outcome::Unmanaged => $report->unmanaged++,
                    Outcome::Skipped => $report->skipped++,
                };

                if ($outcome === Outcome::Created || $outcome === Outcome::Updated || $outcome === Outcome::Completed) {
                    $output->log(sprintf(
                        '%s: %s %s%s.',
                        $language->code,
                        ItemLabel::name($label, $idOf($item), $detail($item)),
                        $outcome->value,
                        ItemLabel::target($outcome, $label, $targetOf($item, $language->code)),
                    ));
                }
            }

            ItemNotes::kept($segments, $language, $output);
        }

        return $report;
    }

    private function translator(Multilingual $multilingual, ?MultilingualWriter $writer): ContentTranslator
    {
        return new ContentTranslator(
            $this->config,
            $multilingual,
            $writer,
            new PostContent(new BlockSegmenter($this->blocks->translatable(...))),
            PostFields::ofPosts($this->declared),
        );
    }

    /**
     * Run some work while this run holds the lock. Null when another run holds it.
     *
     * @template T
     * @param Closure(): T $work
     * @return T|null
     */
    private function locked(Closure $work, Output $output): mixed
    {
        $lock = new RunLock();
        $token = $lock->acquire(time());

        if ($token === null) {
            $output->warning('Another translation run is in progress. Nothing was done.');

            return null;
        }

        try {
            return $work();
        } finally {
            $lock->release($token);
        }
    }

    private function lockedReport(): ContentReport
    {
        $report = new ContentReport();
        $report->locked = true;

        return $report;
    }
}
