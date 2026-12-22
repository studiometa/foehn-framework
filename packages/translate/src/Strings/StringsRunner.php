<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Strings;

use Studiometa\Foehn\Translate\Config\TargetLanguage;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Drivers\Translators;
use Studiometa\Foehn\Translate\Exceptions\TranslatorException;
use Studiometa\Foehn\Translate\Exceptions\UnavailableException;
use Studiometa\Foehn\Translate\Format;
use Studiometa\Foehn\Translate\Memory\KeptInSource;
use Studiometa\Foehn\Translate\Memory\TranslationMemory;
use Studiometa\Foehn\Translate\Run\Budget;
use Studiometa\Foehn\Translate\Run\ItemLabel;
use Studiometa\Foehn\Translate\Run\Output;

/**
 * Translates the strings of the active theme into some languages, and writes their files.
 *
 * `wp foehn-translate strings` and `wp foehn-translate run` use it.
 */
final readonly class StringsRunner
{
    public function __construct(
        private TranslationConfig $config,
        private Translators $translators,
    ) {}

    /**
     * @param array<string, TargetLanguage> $targets
     *
     * @return int The number of translation files written.
     */
    public function run(array $targets, bool $fromMemory, ?string $domain, Budget $budget, Output $output): int
    {
        $theme = wp_get_theme();
        $domains = $domain !== null ? [$domain] : $this->config->textDomains;
        $domains = $domains ?: [$theme->get('TextDomain') ?: $theme->get_stylesheet()];
        $written = 0;

        foreach ($domains as $name) {
            $written += $this->domain($targets, $fromMemory, $name, $budget, $output);
        }

        return $written;
    }

    /**
     * @param array<string, TargetLanguage> $targets
     *
     * @return int The number of translation files written.
     */
    private function domain(array $targets, bool $fromMemory, string $domain, Budget $budget, Output $output): int
    {
        $extractor = new ThemeStrings();
        $strings = $extractor->extract(get_stylesheet_directory(), $domain);

        foreach ($extractor->problems as $problem) {
            $output->warning('Skipped ' . $problem);
        }

        $output->log(sprintf(
            '%d string%s of the text domain "%s".',
            count($strings),
            count($strings) === 1 ? '' : 's',
            $domain,
        ));

        // A theme can ask WordPress for ".mo" files only: it then never reads the files that this run writes.
        if (apply_filters('translation_file_format', 'php', $domain) !== 'php') {
            $output->warning(sprintf(
                'The filter "translation_file_format" asks for ".mo" files for the text domain "%s": WordPress does not read the ".l10n.php" files of this command.',
                $domain,
            ));
        }

        $shippedTranslations = new ShippedTranslations();
        $memory = new TranslationMemory($this->config->memoryDirectory());
        $kept = new KeptInSource($this->config->memoryDirectory());
        $written = 0;

        foreach ($targets as $language) {
            if ($budget->expired()) {
                $output->warning(sprintf(
                    '%s: the time budget ended the run. Run the command again for the rest.',
                    $language->code,
                ));

                continue;
            }

            $stringsTranslator = new StringsTranslator(
                $memory,
                batchSize: $this->config->batchSize,
                timeBudget: $budget->remaining(),
            );

            try {
                $result = $stringsTranslator->translate(
                    $strings,
                    $shippedTranslations->read(get_stylesheet_directory() . '/languages', $domain, $language->locale),
                    $language,
                    $fromMemory ? null : $this->translators->for($language),
                    $domain,
                );
            } catch (UnavailableException $exception) {
                $output->warning(sprintf('%s: skipped: %s', $language->code, $exception->getMessage()));

                continue;
            } catch (TranslatorException $exception) {
                $output->warning(sprintf('%s: failed: %s', $language->code, $exception->getMessage()));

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

            $output->log(sprintf(
                '%s (%s): %d from the theme, %d from the memory, %d translated, %d rejected, %d untranslated.',
                $language->code,
                $language->locale,
                $result->shipped,
                $result->remembered,
                $result->translated,
                $result->rejected,
                $result->untranslated,
            ));

            foreach ($result->rejections as $rejection) {
                $kept->record($language->from(), $language->to(), Format::of($rejection['source']), [$rejection]);

                $output->warning(sprintf(
                    '%s: kept in the source language: "%s" was translated as "%s", but %s.',
                    $language->code,
                    ItemLabel::short($rejection['source']),
                    ItemLabel::short($rejection['translation']),
                    $rejection['reason'],
                ));
            }

            if ($result->timedOut) {
                $output->warning(sprintf(
                    '%s: the time budget ended the run. Run the command again for the rest.',
                    $language->code,
                ));
            }
        }

        return $written;
    }
}
