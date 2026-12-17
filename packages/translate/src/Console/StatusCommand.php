<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Console;

use InvalidArgumentException;
use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Content\Status;
use Studiometa\Foehn\Translate\Hooks\HooksCheck;
use Studiometa\Foehn\Translate\Review\ReviewItems;
use Studiometa\Foehn\Translate\Run\ItemLabel;
use Studiometa\Foehn\Translate\Run\TranslationRun;

#[AsCliCommand(
    name: 'status',
    description: 'Show the translation status of the posts, the terms, the options and the menus',
    longDescription: <<<'DOC'
        ## DESCRIPTION

        Counts the published posts and the terms of the source language by status in each language of
        TranslationConfig, and lists the ids of the outdated posts and terms. It also lists the texts that stay in the
        source language, because the translation of the engine lost a placeholder or changed a tag: a person writes
        their translation, in the review screen or in the translation memory. The terms are counted by taxonomy. The
        options (the strings of Polylang and the translatable settings) are counted by kind. The menus are listed by theme location and language, with their status. They need Polylang.

        untranslated: there is no translation. translated: the translation is as the machine wrote it, and
        the source did not change. outdated: the source changed since. edited: Føhn wrote the translation and a person
        changed it. unmanaged: Føhn never wrote the translation (a person or another tool did). The commands never
        overwrite an edited or an unmanaged translation.

        ## OPTIONS

        [--language=<code>]
        : The language codes to show, as in TranslationConfig::$languages, separated by commas. Default: all.

        [--review]
        : List the translations that need a person instead of counting them: a machine translation that nobody approved, and a translation that a person changed whose source changed since. Each item has one line, in a group for the posts, the terms, the menus and the options: the language, the type and the id, the title, the review state and the edit link (last, so that it can wrap alone). For the posts and the terms that a person changed whose source changed since, it shows the `--retranslate` command that translates them again and keeps the edits that still fit. It stores the review state of each post and term again. The menus and the options are listed when a person changed them and the source changed since.

        [--format=<format>]
        : With --review, print the items for a machine: `table`, `json`, `csv`, `yaml` or `count`, as WP-CLI does. Default: one line for each item.

        [--post-type=<type>]
        : The post type. Default: each translated public post type. With this option and no --taxonomy, the terms, the options and the menus are not shown.

        [--taxonomy=<taxonomy>]
        : The taxonomy. Default: each translated taxonomy. With this option and no --post-type, the posts, the options and the menus are not shown.

        ## EXAMPLES

            wp foehn-translate status

            wp foehn-translate status --review --post-type=page

            wp foehn-translate status --language=de

            wp foehn-translate status --review --format=json
        DOC,
)]
final readonly class StatusCommand implements CliCommandInterface
{
    /** The most texts that the command names for a language. */
    private const int KEPT_LINES = 50;

    public function __construct(
        private WpCli $cli,
        private TranslationConfig $config,
        private TranslationRun $run,
        private ReviewItems $items,
        private ?HooksCheck $hooks = null,
    ) {}

    /**
     * @param array<int, string> $args
     * @param array<string, string> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $this->hooks?->warn($this->cli);

        if ($this->config->targets() === []) {
            $this->cli->warning('TranslationConfig has no language: there is nothing to translate.');

            return;
        }

        try {
            $targets = Languages::select($this->config, $assocArgs);
        } catch (InvalidArgumentException $exception) {
            $this->cli->error($exception->getMessage());

            return;
        }

        $showPosts = ($assocArgs['taxonomy'] ?? null) === null || ($assocArgs['post-type'] ?? null) !== null;
        $showTerms = ($assocArgs['post-type'] ?? null) === null || ($assocArgs['taxonomy'] ?? null) !== null;
        $showMenus =
            ($assocArgs['post-type'] ?? null) === null
            && ($assocArgs['taxonomy'] ?? null) === null
            && $this->run->contentProblem() === null;
        $showOptions = $showMenus;

        if (array_key_exists('review', $assocArgs)) {
            new ReviewReport($this->cli, $this->items, $this->run)->print(
                $targets,
                $assocArgs,
                $showPosts,
                $showTerms,
                $showMenus,
            );

            return;
        }

        try {
            $posts = $showPosts ? $this->run->sources($assocArgs['post-type'] ?? null) : [];
            $statuses = $this->run->statuses($targets, $posts);
            $terms = $showTerms ? $this->run->termSources($assocArgs['taxonomy'] ?? null) : [];
            $termStatuses = $this->run->termStatuses($targets, $terms);
            $options = $showOptions ? $this->run->optionSources() : [];
            $optionStatuses = $this->run->optionStatuses($targets, $options);
            $menuStatuses = $showMenus ? $this->run->menuStatuses($targets, $this->run->menuSources()) : [];
        } catch (InvalidArgumentException $exception) {
            $this->cli->error($exception->getMessage());

            return;
        }

        if ($showPosts) {
            $this->cli->log(sprintf(
                '%d post%s in the source language.',
                count($posts),
                count($posts) === 1 ? '' : 's',
            ));

            $rows = [];

            foreach ($statuses as $code => $byStatus) {
                $rows[] = ['language' => $code] + $this->counts($byStatus);
            }

            $this->cli->table($rows, ['language', ...array_column(Status::cases(), 'value')]);
            $this->outdated($statuses, null);
        }

        if ($showTerms) {
            $this->terms($terms, $termStatuses);
        }

        if ($showOptions) {
            $this->options($options, $optionStatuses);
        }

        if ($showMenus) {
            $this->menus($menuStatuses);
        }

        // The whole view only: a view of one post type or one taxonomy is about that content.
        if (($assocArgs['post-type'] ?? null) === null && ($assocArgs['taxonomy'] ?? null) === null) {
            $this->kept($this->run->keptInSource($targets));
        }
    }

    /**
     * Name the texts that stay in the source language, so that a person can write their translation.
     *
     * @param array<string, list<array{source: string, translation: string, reason: string}>> $kept
     */
    private function kept(array $kept): void
    {
        foreach ($kept as $code => $texts) {
            if ($texts === []) {
                continue;
            }

            $this->cli->log(sprintf(
                '%s: %d text%s kept in the source language, because the translation of the engine failed the checks. Write their translation, or change the source text.',
                $code,
                count($texts),
                count($texts) === 1 ? '' : 's',
            ));

            foreach (array_slice($texts, 0, self::KEPT_LINES) as $text) {
                $this->cli->log(sprintf('  "%s" (%s)', ItemLabel::short($text['source']), $text['reason']));
            }

            if (count($texts) > self::KEPT_LINES) {
                $this->cli->log(sprintf('  and %d more.', count($texts) - self::KEPT_LINES));
            }
        }
    }

    /**
     * @param list<\WP_Term> $terms
     * @param array<string, array<string, array<string, list<int>>>> $termStatuses
     */
    private function terms(array $terms, array $termStatuses): void
    {
        $this->cli->log(sprintf('%d term%s in the source language.', count($terms), count($terms) === 1 ? '' : 's'));

        $rows = [];

        foreach ($termStatuses as $taxonomy => $byLanguage) {
            foreach ($byLanguage as $code => $byStatus) {
                $rows[] = ['taxonomy' => $taxonomy, 'language' => $code] + $this->counts($byStatus);
            }
        }

        if ($rows !== []) {
            $this->cli->table($rows, ['taxonomy', 'language', ...array_column(Status::cases(), 'value')]);
        }

        foreach ($termStatuses as $taxonomy => $byLanguage) {
            $this->outdated($byLanguage, $taxonomy);
        }
    }

    /**
     * @param list<string> $options
     * @param array<string, array<string, array<string, list<string>>>> $optionStatuses
     */
    private function options(array $options, array $optionStatuses): void
    {
        $this->cli->log(sprintf(
            '%d option%s in the source language.',
            count($options),
            count($options) === 1 ? '' : 's',
        ));

        $rows = [];

        foreach ($optionStatuses as $kind => $byLanguage) {
            foreach ($byLanguage as $code => $byStatus) {
                $rows[] = ['kind' => $kind, 'language' => $code] + $this->counts($byStatus);
            }
        }

        if ($rows !== []) {
            $this->cli->table($rows, ['kind', 'language', ...array_column(Status::cases(), 'value')]);
        }
    }

    /**
     * @param array<string, array<string, Status>> $menuStatuses
     */
    private function menus(array $menuStatuses): void
    {
        // A theme with no menu in the source language has nothing to show.
        if ($menuStatuses === []) {
            return;
        }

        $this->cli->log(sprintf(
            '%d menu location%s with a menu in the source language.',
            count($menuStatuses),
            count($menuStatuses) === 1 ? '' : 's',
        ));

        $rows = [];

        foreach ($menuStatuses as $location => $byLanguage) {
            foreach ($byLanguage as $code => $status) {
                $rows[] = ['location' => $location, 'language' => $code, 'status' => $status->value];
            }
        }

        if ($rows !== []) {
            $this->cli->table($rows, ['location', 'language', 'status']);
        }
    }

    /**
     * @param array<string, list<int|string>> $byStatus
     *
     * @return array<string, int>
     */
    private function counts(array $byStatus): array
    {
        $row = [];

        foreach (Status::cases() as $status) {
            $row[$status->value] = count($byStatus[$status->value]);
        }

        return $row;
    }

    /**
     * @param array<string, array<string, list<int>>> $statuses
     */
    private function outdated(array $statuses, ?string $taxonomy): void
    {
        foreach ($statuses as $code => $byStatus) {
            if ($byStatus[Status::Outdated->value] === []) {
                continue;
            }

            $this->cli->log(sprintf(
                '%s outdated%s: %s',
                $code,
                $taxonomy !== null ? ' ' . $taxonomy . ' terms' : '',
                implode(', ', $byStatus[Status::Outdated->value]),
            ));
        }
    }
}
