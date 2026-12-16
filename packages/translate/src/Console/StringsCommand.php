<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Console;

use InvalidArgumentException;
use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Drivers\Translators;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Strings\StringsRunner;

// This command writes only to the languages directory, and a deploy runs it with --from-memory, so it does
// not declare `writes: true`: that would stop it in production.
#[AsCliCommand(name: 'strings', description: 'Translate the strings of the theme', longDescription: <<<'DOC'
    ## DESCRIPTION

    Finds the strings of the theme (PHP classes and Twig templates) for a text domain, and writes
    WP_LANG_DIR/themes/<domain>-<locale>.l10n.php for each language of TranslationConfig.

    The translations that the theme ships, in languages/<locale>.mo or .l10n.php, win. The strings
    that they do not cover come from the translation memory, and then from the translator of the
    language. A translation whose placeholders or HTML tags differ from the source is not kept:
    WordPress shows the source string.

    ## OPTIONS

    [--language=<code>]
    : The language codes to translate into, as in TranslationConfig::$languages, separated by commas. Default: all. `--locale` is the old name of this option.

    [--from-memory]
    : Do not call the translator. Use only the translations that the memory has. For a deploy.

    [--domain=<domain>]
    : The text domain. Default: the text domain of the active theme.

    ## EXAMPLES

        # Translate the missing strings of every language
        wp foehn-translate strings

        # Write the files from the translation memory only
        wp foehn-translate strings --from-memory

        # One language
        wp foehn-translate strings --language=fr
    DOC)]
final readonly class StringsCommand implements CliCommandInterface
{
    public function __construct(
        private WpCli $cli,
        private TranslationConfig $config,
        private Translators $translators,
    ) {}

    /**
     * @param array<int, string> $args
     * @param array<string, string> $assocArgs
     */
    public function __invoke(array $args, array $assocArgs): void
    {
        $targets = $this->config->targets();

        if ($targets === []) {
            $this->cli->warning('TranslationConfig has no language: there is nothing to translate.');

            return;
        }

        // `--locale` is the old name of `--language`.
        $assocArgs['language'] ??= $assocArgs['locale'] ?? null;

        if ($assocArgs['language'] === null) {
            unset($assocArgs['language']);
        }

        try {
            $targets = Languages::select($this->config, $assocArgs);
        } catch (InvalidArgumentException $exception) {
            $this->cli->error($exception->getMessage());

            return;
        }

        $written = new StringsRunner($this->config, $this->translators)->run(
            $targets,
            ($assocArgs['from-memory'] ?? null) !== null,
            $assocArgs['domain'] ?? null,
            Budget::seconds($this->config->timeBudget),
            new CliOutput($this->cli),
        );

        if ($written === 0) {
            $this->cli->warning('No translation file written.');

            return;
        }

        $this->cli->success(sprintf('%d translation file%s written.', $written, $written === 1 ? '' : 's'));
    }
}
