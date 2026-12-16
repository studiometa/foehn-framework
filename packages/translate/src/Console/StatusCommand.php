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
use Studiometa\Foehn\Translate\Run\TranslationRun;

#[AsCliCommand(
    name: 'status',
    description: 'Show the translation status of the posts, the terms, the options and the menus',
    longDescription: <<<'DOC'
        ## DESCRIPTION

        Counts the published posts and the terms of the source language by status in each language of
        TranslationConfig, and lists the ids of the outdated posts and terms. The terms are counted by taxonomy. The
        options (the strings of Polylang and the translatable settings) are counted by kind. The menus are listed by theme location and language, with their status. They need Polylang.

        untranslated: there is no translation. translated: the translation is as the machine wrote it, and
        the source did not change. outdated: the source changed since. edited: a person wrote or changed the
        translation, and the command never overwrites it.

        ## OPTIONS

        [--review]
        : List the translations that need a person instead of counting them: a machine translation that nobody approved, and a translation that a person changed whose source changed since. Each row has the id, the title and the edit link. For the posts and the terms that a person changed whose source changed since, it shows the `--retranslate` command that translates them again and keeps the edits that still fit. It stores the review state of each post and term again. The menus and the options are listed when a person changed them and the source changed since.

        [--post-type=<type>]
        : The post type. Default: each translated public post type. With this option and no --taxonomy, the terms, the options and the menus are not shown.

        [--taxonomy=<taxonomy>]
        : The taxonomy. Default: each translated taxonomy. With this option and no --post-type, the posts, the options and the menus are not shown.

        ## EXAMPLES

            wp foehn-translate status

            wp foehn-translate status --review --post-type=page
        DOC,
)]
final readonly class StatusCommand implements CliCommandInterface
{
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

        $targets = $this->config->targets();

        if ($targets === []) {
            $this->cli->warning('TranslationConfig has no language: there is nothing to translate.');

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
            $this->review($targets, $assocArgs, $showPosts, $showTerms, $showMenus);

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
    }

    /**
     * List the translations that need a person.
     *
     * @param array<string, \Studiometa\Foehn\Translate\Config\TargetLanguage> $targets
     * @param array<string, string> $assocArgs
     */
    private function review(array $targets, array $assocArgs, bool $showPosts, bool $showTerms, bool $showSite): void
    {
        try {
            $rows = [
                ...(
                    $showPosts
                        ? $this->items->posts($targets, $this->run->sources($assocArgs['post-type'] ?? null))
                        : []
                ),
                ...(
                    $showTerms
                        ? $this->items->terms($targets, $this->run->termSources($assocArgs['taxonomy'] ?? null))
                        : []
                ),
                ...($showSite ? $this->items->menus($targets, $this->run->menuSources()) : []),
                ...($showSite ? $this->items->options($targets, $this->run->optionSources()) : []),
            ];
        } catch (InvalidArgumentException $exception) {
            $this->cli->error($exception->getMessage());

            return;
        }

        if ($rows === []) {
            $this->cli->success('No translation needs a person.');

            return;
        }

        $this->cli->log(sprintf(
            '%d translation%s need%s a person.',
            count($rows),
            count($rows) === 1 ? '' : 's',
            count($rows) === 1 ? 's' : '',
        ));
        $this->cli->table($rows, ['type', 'language', 'id', 'title', 'review', 'edit']);

        foreach (ReviewItems::hints($rows) as $hint) {
            $this->cli->log('To translate again with the edits of the person: ' . $hint);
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
