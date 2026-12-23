<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Config;

use InvalidArgumentException;

/**
 * Configuration of the machine translation.
 *
 * ```php
 * // app/translation.config.php
 * use Studiometa\Foehn\Translate\Config\TranslationConfig;
 *
 * return new TranslationConfig(
 *     source: 'en',
 *     languages: [
 *         'fr' => ['locale' => 'fr_FR'],
 *         'de' => ['locale' => 'de_DE', 'driver' => 'fake'],
 *     ],
 * );
 * ```
 */
final readonly class TranslationConfig
{
    public const string DEFAULT_DRIVER = 'bergamot';

    /**
     * The statuses that a new translation can have.
     */
    public const array POST_STATUSES = ['draft', 'pending', 'private', 'publish'];

    /**
     * @param string $source The language code of the source strings of the theme.
     * @param array<string, array{locale: string, pair?: string, driver?: string}> $languages The languages to
     *        translate into, by code. `locale` is the WordPress locale. `pair` is the engine pair, and is
     *        `<source>-<code>` when it is not given. `driver` is `bergamot` or `fake`, and is `$driver`
     *        when it is not given.
     * @param string $driver The driver of a language that does not name one.
     * @param int $batchSize The most texts one call of the engine translates.
     * @param int $timeBudget The seconds after which a command stops calling the engine. The strings that are
     *        left stay untranslated until the next run. 0 is no limit.
     * @param string|null $directory The languages directory. Null is `WP_LANG_DIR`. The translation memory is
     *        in its `foehn-translate` directory, and the translated strings in its `themes` directory.
     * @param string $postStatus The status of a new translation of a post: `draft`, `pending`, `private` or `publish`.
     * @param bool $cron Whether a daily job runs `wp foehn-translate run` with the Action Scheduler of Føhn.
     * @param int $cronTimeBudget The seconds that the job may use. A job is short: it takes the next posts
     *        in the next run.
     * @param string|null $wpmlConfigFile The file that `wp foehn-translate config` writes. Null is
     *        `wpml-config.xml` in the folder of the active theme. A project that is not a theme sets it, for
     *        example to a file of `mu-plugins`: Polylang reads `wpml-config.xml` in the active theme, in its parent
     *        theme, in the plugins and in `mu-plugins`. The hand-written base file is `wpml-config.base.xml`, in the
     *        same folder.
     * @param list<string> $textDomains The text domains of the strings of the theme. Empty is the text domain of
     *        the active theme.
     */
    public function __construct(
        public string $source = 'en',
        public array $languages = [],
        public string $driver = self::DEFAULT_DRIVER,
        public int $batchSize = 50,
        public int $timeBudget = 240,
        public ?string $directory = null,
        public string $postStatus = 'draft',
        public bool $cron = false,
        public int $cronTimeBudget = 20,
        public ?string $wpmlConfigFile = null,
        public array $textDomains = [],
    ) {
        if (!in_array($postStatus, self::POST_STATUSES, true)) {
            throw new InvalidArgumentException(sprintf(
                'The post status "%s" is not allowed in TranslationConfig::$postStatus (%s).',
                $postStatus,
                implode(', ', self::POST_STATUSES),
            ));
        }
    }

    /**
     * The status of a new translation of a source with this status. It is never more public than its source: a
     * translation of a draft, of a private or of a scheduled post does not get the status `publish`.
     */
    public function statusFor(string $source): string
    {
        return $this->postStatus === 'publish' ? $source : $this->postStatus;
    }

    /**
     * The languages to translate into, by code.
     *
     * @return array<string, TargetLanguage>
     */
    public function targets(): array
    {
        $targets = [];

        foreach ($this->languages as $code => $language) {
            $targets[$code] = new TargetLanguage(
                $code,
                $language['locale'],
                $language['pair'] ?? $this->source . '-' . $code,
                $language['driver'] ?? $this->driver,
            );
        }

        return $targets;
    }

    /**
     * One language, by its code.
     *
     * @throws InvalidArgumentException When the code is not in `languages`.
     */
    public function target(string $code): TargetLanguage
    {
        return $this->targets()[$code] ?? throw new InvalidArgumentException(sprintf(
            'The language "%s" is not in TranslationConfig::$languages (%s).',
            $code,
            implode(', ', array_keys($this->languages)) ?: 'none',
        ));
    }

    /**
     * The file that `wp foehn-translate config` writes.
     */
    public function wpmlConfigPath(): string
    {
        return $this->wpmlConfigFile ?? rtrim(get_stylesheet_directory(), '/') . '/wpml-config.xml';
    }

    /**
     * The hand-written file that the generated file merges in, next to the generated file.
     */
    public function wpmlBasePath(): string
    {
        return dirname($this->wpmlConfigPath()) . '/wpml-config.base.xml';
    }

    /**
     * The languages directory, without a trailing slash.
     */
    public function directory(): string
    {
        if ($this->directory !== null) {
            return rtrim($this->directory, '/');
        }

        return rtrim(defined('WP_LANG_DIR') ? (string) constant('WP_LANG_DIR') : sys_get_temp_dir(), '/');
    }

    /**
     * The directory of the translation memory.
     */
    public function memoryDirectory(): string
    {
        return $this->directory() . '/foehn-translate';
    }

    /**
     * The directory of the translated theme strings.
     */
    public function themesDirectory(): string
    {
        return $this->directory() . '/themes';
    }
}
