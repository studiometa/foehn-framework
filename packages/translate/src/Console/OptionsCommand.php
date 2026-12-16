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
    name: 'options',
    description: 'Translate the strings of Polylang and the translatable settings of Føhn',
    longDescription: <<<'DOC'
        ## DESCRIPTION

        Translates the texts that a site keeps in options, in two groups. It needs Polylang.

        The strings of Polylang are the ones of "Languages > Translations": the site title, the tagline, the strings
        that themes and plugins register with pll_register_string(), the options that wpml-config.xml lists in
        <admin-texts>, and the titles and texts of widgets. The date and time formats are not texts, so they are left out.
        A string is translated only when it has no translation in the language, as Polylang Pro does. The translation
        is saved as the screen of Polylang saves it.

        The translatable settings are the ones that a theme or a plugin declares with Setting::string(translatable: true).
        The value of the source language is translated into the value of the language, when that value is empty.

        Føhn keeps a record of what it wrote. A translation that a person wrote or changed is never overwritten. A
        setting that Føhn translated, and that nobody changed, is translated again when its source changed. A string
        of Polylang whose text changed is a new string: it is translated, and the old translation goes when Føhn wrote
        it and nobody changed it. The command stops cleanly when the time budget of TranslationConfig is spent: run it
        again for the rest.

        A string is in the list only when the code that registers it ran. Under WP-CLI, the code that registers on the
        "init" hook has run. A string that a plugin registers only in a screen of the admin is not in the list.

        ## OPTIONS

        [--language=<code>]
        : The language code to translate into, as in TranslationConfig::$languages. Default: all.

        [--limit=<n>]
        : The most options to write in this run. Default: no limit.

        ## EXAMPLES

            # Translate the options that are not translated yet, or that are outdated
            wp foehn-translate options

            # The strings and the settings, into German
            wp foehn-translate options --language=de
        DOC,
)]
final readonly class OptionsCommand implements CliCommandInterface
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
        } catch (InvalidArgumentException $exception) {
            $this->cli->error($exception->getMessage());

            return;
        }

        $keys = $this->run->optionSources();

        $this->cli->log(sprintf('%d option%s in the source language.', count($keys), count($keys) === 1 ? '' : 's'));

        $report = $this->run->options(
            $targets,
            $keys,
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
