<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Console;

use InvalidArgumentException;
use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Hooks\HooksCheck;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Run\TranslationRun;

// This command is made to run on the server that serves the site, so it does not declare `writes: true`:
// that would stop it in production.
#[AsCliCommand(name: 'content', description: 'Translate the posts into drafts', longDescription: <<<'DOC'
    ## DESCRIPTION

    Translates the title, the excerpt and the blocks of the published posts of the source language,
    and keeps each translation as a draft linked to its source. It needs Polylang.

    A post is translated again only when its source changed and nobody edited the translation. A
    translation that a person wrote or changed is never overwritten. A run learns from such a
    translation: the segments that the person wrote go to the translation memory as human entries,
    and they win over the engine. The texts that the translation memory has cost no engine call. The command stops cleanly when the time budget of
    TranslationConfig is spent: run it again for the rest.

    ## OPTIONS

    [--post-type=<type>]
    : The post type to translate. Default: each translated public post type.

    [--language=<code>]
    : The language code to translate into, as in TranslationConfig::$languages. Default: all.

    [--limit=<n>]
    : The most translations to write in this run. Default: no limit.

    [--ids=<ids>]
    : Only these posts, as a comma-separated list of ids.

    [--retranslate]
    : Translate again the posts that a person edited, with the current source. It needs --ids, so that each post is a choice. The translation memory learns what the person wrote first: each segment that did not change keeps the text of the person, and each segment that changed goes to the engine. The result is a machine translation again, to review.

    ## EXAMPLES

        # Translate the posts that are not translated yet, or that are outdated
        wp foehn-translate content

        # The pages, into French, ten at a time
        wp foehn-translate content --post-type=page --language=fr --limit=10

        # Two posts
        wp foehn-translate content --ids=12,34

        # A post that a person edited, whose source changed: keep the edits that still fit
        wp foehn-translate content --ids=12 --retranslate
    DOC)]
final readonly class ContentCommand implements CliCommandInterface
{
    public function __construct(
        private WpCli $cli,
        private TranslationConfig $config,
        private TranslationRun $run,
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

        $problem = $this->run->contentProblem();

        if ($problem !== null) {
            $this->cli->error($problem);

            return;
        }

        $retranslate = array_key_exists('retranslate', $assocArgs);

        if ($retranslate && ($assocArgs['ids'] ?? null) === null) {
            $this->cli->error('--retranslate needs --ids: translate again only the posts that you choose.');

            return;
        }

        try {
            if (($assocArgs['language'] ?? null) !== null) {
                $targets = [$assocArgs['language'] => $this->config->target($assocArgs['language'])];
            }

            $ids = ($assocArgs['ids'] ?? null) !== null
                ? array_values(array_filter(array_map(intval(...), explode(',', $assocArgs['ids']))))
                : null;
            $posts = $this->run->sources($assocArgs['post-type'] ?? null, $ids);
        } catch (InvalidArgumentException $exception) {
            $this->cli->error($exception->getMessage());

            return;
        }

        $this->cli->log(sprintf('%d post%s in the source language.', count($posts), count($posts) === 1 ? '' : 's'));

        $report = $this->run->content(
            $targets,
            $posts,
            max(0, (int) ($assocArgs['limit'] ?? 0)),
            Budget::seconds($this->config->timeBudget),
            new CliOutput($this->cli),
            $retranslate,
        );

        if ($report->locked) {
            return;
        }

        $this->cli->success(sprintf(
            '%d created, %d updated, %d up to date, %d edited by a person, %d failed.',
            $report->created,
            $report->updated,
            $report->upToDate,
            $report->edited,
            $report->failed,
        ));
    }
}
