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
#[AsCliCommand(name: 'terms', description: 'Translate the terms of the translated taxonomies', longDescription: <<<'DOC'
    ## DESCRIPTION

    Translates the name and the description of the terms of the source language, and the term meta that
    wpml-config.xml marks "translate". Each translation is a term of the target language, linked to its
    source. It needs Polylang.

    The parent of a term is the translation of its parent. The slug comes from the translated name, and
    Polylang makes it unique. The default category is left out: Polylang makes one for each language.
    Run this command before `content`, so that the new translations of the posts get the translated terms.

    A term is translated again only when its source changed and nobody edited the translation. A
    translation that a person wrote or changed is never overwritten. A run learns from such a
    translation: the segments that the person wrote go to the translation memory as human entries,
    and they win over the engine. The command stops cleanly when the
    time budget of TranslationConfig is spent: run it again for the rest.

    ## OPTIONS

    [--taxonomy=<taxonomy>]
    : The taxonomy to translate. Default: each translated taxonomy.

    [--language=<code>]
    : The language code to translate into, as in TranslationConfig::$languages. Default: all.

    [--limit=<n>]
    : The most translations to write in this run. Default: no limit.

    [--ids=<ids>]
    : Only these terms, as a comma-separated list of ids.

    [--retranslate]
    : Translate again the terms that a person edited, with the current source. It needs --ids, so that each term is a choice. The translation memory learns what the person wrote first: each segment that did not change keeps the text of the person, and each segment that changed goes to the engine. The result is a machine translation again, to review.

    ## EXAMPLES

        # Translate the terms that are not translated yet, or that are outdated
        wp foehn-translate terms

        # The categories, into French, ten at a time
        wp foehn-translate terms --taxonomy=category --language=fr --limit=10

        # A term that a person edited, whose source changed: keep the edits that still fit
        wp foehn-translate terms --ids=12 --retranslate
    DOC)]
final readonly class TermsCommand implements CliCommandInterface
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
            $this->cli->error('--retranslate needs --ids: translate again only the terms that you choose.');

            return;
        }

        try {
            if (($assocArgs['language'] ?? null) !== null) {
                $targets = [$assocArgs['language'] => $this->config->target($assocArgs['language'])];
            }

            $ids = ($assocArgs['ids'] ?? null) !== null
                ? array_values(array_filter(array_map(intval(...), explode(',', $assocArgs['ids']))))
                : null;
            $terms = $this->run->termSources($assocArgs['taxonomy'] ?? null, $ids);
        } catch (InvalidArgumentException $exception) {
            $this->cli->error($exception->getMessage());

            return;
        }

        $this->cli->log(sprintf('%d term%s in the source language.', count($terms), count($terms) === 1 ? '' : 's'));

        $report = $this->run->terms(
            $targets,
            $terms,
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
