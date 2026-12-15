<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Console;

use InvalidArgumentException;
use Studiometa\Foehn\Attributes\AsCliCommand;
use Studiometa\Foehn\Console\CliCommandInterface;
use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Drivers\Translators;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Exceptions\UnavailableException;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Strings\L10nFile;
use Studiometa\Foehn\Translate\Strings\ShippedTranslations;
use Studiometa\Foehn\Translate\Strings\StringsTranslator;
use Studiometa\Foehn\Translate\Strings\ThemeStrings;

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

    [--locale=<code>]
    : The language code to translate into, as in TranslationConfig::$languages. Default: all.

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
        wp foehn-translate strings --locale=fr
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

        $code = $assocArgs['locale'] ?? null;

        if ($code !== null) {
            try {
                $targets = [$code => $this->config->target($code)];
            } catch (InvalidArgumentException $exception) {
                $this->cli->error($exception->getMessage());

                return;
            }
        }

        $fromMemory = ($assocArgs['from-memory'] ?? null) !== null;
        $theme = wp_get_theme();
        $domain = $assocArgs['domain'] ?? ($theme->get('TextDomain') ?: $theme->get_stylesheet());

        $extractor = new ThemeStrings();
        $strings = $extractor->extract(get_stylesheet_directory(), $domain);

        foreach ($extractor->problems as $problem) {
            $this->cli->warning('Skipped ' . $problem);
        }

        $this->cli->log(sprintf(
            '%d string%s of the text domain "%s".',
            count($strings),
            count($strings) === 1 ? '' : 's',
            $domain,
        ));

        $shippedTranslations = new ShippedTranslations();
        $stringsTranslator = new StringsTranslator(
            new TranslationMemory($this->config->memoryDirectory()),
            batchSize: $this->config->batchSize,
            timeBudget: $this->config->timeBudget,
        );
        $written = 0;

        foreach ($targets as $language) {
            try {
                $result = $stringsTranslator->translate(
                    $strings,
                    $shippedTranslations->read(get_stylesheet_directory() . '/languages', $domain, $language->locale),
                    $language,
                    $fromMemory ? null : $this->translators->for($language),
                    $domain,
                );
            } catch (UnavailableException $exception) {
                $this->cli->warning(sprintf('%s: skipped: %s', $language->code, $exception->getMessage()));

                continue;
            } catch (TranslatorException $exception) {
                $this->cli->warning(sprintf('%s: failed: %s', $language->code, $exception->getMessage()));

                continue;
            }

            $directory = $this->config->themesDirectory();
            L10nFile::write(
                $directory . '/' . $domain . '-' . $language->locale . '.l10n.php',
                $result->headers,
                $result->messages,
            );
            L10nFile::forget($directory);
            $written++;

            $this->cli->log(sprintf(
                '%s (%s): %d from the theme, %d from the memory, %d translated, %d rejected, %d untranslated.',
                $language->code,
                $language->locale,
                $result->shipped,
                $result->remembered,
                $result->translated,
                $result->rejected,
                $result->untranslated,
            ));

            if ($result->timedOut) {
                $this->cli->warning(sprintf(
                    '%s: the time budget ended the run. Run the command again for the rest.',
                    $language->code,
                ));
            }
        }

        if ($written === 0) {
            $this->cli->warning('No translation file written.');

            return;
        }

        $this->cli->success(sprintf('%d translation file%s written.', $written, $written === 1 ? '' : 's'));
    }
}
