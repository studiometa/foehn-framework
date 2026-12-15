<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Jobs\TranslationCron;

beforeEach(function () {
    wp_stub_reset();
    $this->wpdb = $GLOBALS['wpdb'] ?? null;
    $GLOBALS['wpdb'] = migrationLockDatabase();
    $GLOBALS['pll_stub_languages'] = [];
    $this->directory = translateTempDirectory();
    mkdir($this->directory . '/theme', 0o777, true);
    $GLOBALS['wp_stub_stylesheet_directory'] = $this->directory . '/theme';
    file_put_contents($this->directory . '/theme/Hooks.php', "<?php __('Hello', 'test-theme');");
    $this->job = fn(bool $cron, array $languages) => new TranslationCron(
        $config = new TranslationConfig(
            languages: $languages,
            directory: $this->directory . '/languages',
            cron: $cron,
            cronTimeBudget: 5,
        ),
        translateRun($config),
    );
    $this->file = $this->directory . '/languages/themes/test-theme-fr_FR.l10n.php';
});

afterEach(function () {
    $GLOBALS['wpdb'] = $this->wpdb;
    unset($GLOBALS['wp_stub_stylesheet_directory']);
    translateRemoveDirectory($this->directory);
});

describe('TranslationCron', function () {
    it('does nothing unless the config turns it on', function () {
        ($this->job)(false, ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake']])();

        expect(is_file($this->file))->toBeFalse();
    });

    it('does nothing without a language', function () {
        ($this->job)(true, [])();

        expect(is_dir($this->directory . '/languages'))->toBeFalse();
    });

    it('translates for the time budget of the job', function () {
        ($this->job)(true, ['fr' => ['locale' => 'fr_FR', 'driver' => 'fake']])();

        expect(is_file($this->file))->toBeTrue();
    });
});
