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
#[AsCliCommand(
    name: 'menus',
    description: 'Translate the navigation menus of the theme locations',
    longDescription: <<<'DOC'
        ## DESCRIPTION

        Translates the menu of each theme location that has a menu in the source language and none in the target
        language. The new menu has the structure of the source menu, as with the WPML mode "same structure as the
        default language", and Polylang uses it for the location in the target language. It needs Polylang.

        An item that points to a post or a term points to its translation. An item whose target has no published
        translation is left out, and so are its children. A custom link keeps its URL, unless it points to the home
        page, to a page of the site that has a translation, or to the archive of a post type: it then points to the
        page of the target language. The title, the title attribute and the description of an item are translated.
        Run this command after `content`, because the items need the translated posts.

        A menu is built again only when the source menu changed (an item, its order, its text, or the translation
        or the publication of a target) and nobody edited the translated menu. A menu that a person made or changed
        is never overwritten. Menus of block themes (wp_navigation posts) are not translated. The command stops
        cleanly when the time budget of TranslationConfig is spent: run it again for the rest.

        ## OPTIONS

        [--location=<location>]
        : The theme location to translate. Default: each location that has a menu in the source language.

        [--language=<code>]
        : The language code to translate into, as in TranslationConfig::$languages. Default: all.

        [--limit=<n>]
        : The most menus to write in this run. Default: no limit.

        ## EXAMPLES

            # Translate the menus that are not translated yet, or that are outdated
            wp foehn-translate menus

            # The header menu, into German
            wp foehn-translate menus --location=header --language=de
        DOC,
)]
final readonly class MenusCommand implements CliCommandInterface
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

        try {
            if (($assocArgs['language'] ?? null) !== null) {
                $targets = [$assocArgs['language'] => $this->config->target($assocArgs['language'])];
            }

            $locations = $this->run->menuSources($assocArgs['location'] ?? null);
        } catch (InvalidArgumentException $exception) {
            $this->cli->error($exception->getMessage());

            return;
        }

        $this->cli->log(sprintf(
            '%d menu location%s with a menu in the source language.',
            count($locations),
            count($locations) === 1 ? '' : 's',
        ));

        $report = $this->run->menus(
            $targets,
            $locations,
            max(0, (int) ($assocArgs['limit'] ?? 0)),
            Budget::seconds($this->config->timeBudget),
            new CliOutput($this->cli),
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
