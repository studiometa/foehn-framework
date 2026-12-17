<?php

declare(strict_types=1);

use Studiometa\Foehn\Console\WpCli;
use Studiometa\Foehn\Translate\Config\TranslationConfig;
use Studiometa\Foehn\Translate\Console\ConfigCommand;
use Studiometa\Foehn\Translate\Content\FoehnBlocks;
use Studiometa\Foehn\Translate\Tests\Support\Declared\BrokenFields;
use Studiometa\Foehn\Translate\Tests\Support\Declared\Genre;
use Studiometa\Foehn\Translate\Tests\Support\Declared\TermFields;

beforeEach(function () {
    wp_stub_reset();
    $this->directory = translateTempDirectory();
    $this->theme = $this->directory . '/theme';
    mkdir($this->theme, 0o777, true);
    $GLOBALS['wp_stub_stylesheet_directory'] = $this->theme;
    $this->config = new TranslationConfig(directory: $this->directory . '/languages');
    $this->run = function (array $args = [], ?TranslationConfig $config = null, ?\Studiometa\Foehn\Translate\Wpml\DeclaredFields $declared = null): void {
        new ConfigCommand(
            new WpCli(),
            $config ?? $this->config,
            $declared ?? declaredFields(),
            new FoehnBlocks(translateDiscoveryRunner()),
        )([], $args);
    };
    // Each field of these models and field groups has a mode.
    $this->complete = fn() => declaredFields([Genre::class], [TermFields::class]);
});

afterEach(function () {
    translateRemoveDirectory($this->directory);
});

describe('ConfigCommand', function () {
    it('writes wpml-config.xml in the folder of the active theme', function () {
        ($this->run)();

        $xml = (string) file_get_contents($this->theme . '/wpml-config.xml');

        expect($xml)->toContain('<custom-field action="translate">client</custom-field>');
        expect(translateCliMessages('success'))->toBe(['Wrote ' . $this->theme . '/wpml-config.xml.']);
        expect(translateCliMessages('error'))->toBe([]);
    });

    it('lists the fields with no mode, with a suggestion, and does not fail without --strict', function () {
        ($this->run)();

        $log = implode("\n", translateCliMessages('log'));

        expect($log)->toContain('5 fields have no translation mode.');
        expect($log)->toContain('  subtitle (text, post): suggested translate. #[AsPostMeta(key: \'subtitle\')]');
        expect($log)->toContain('  rating (integer, post): suggested copy.');
        expect($log)->toContain('  raw (string, post): suggested none, it is a choice.');
        expect($log)->toContain('  faq_*_answer (textarea, post): suggested translate.');
        expect(translateCliMessages('error'))->toBe([]);
    });

    it('fails with --strict when a field has no mode', function () {
        ($this->run)(['strict' => true]);

        expect(translateCliMessages('error'))->toBe(['5 fields have no translation mode.']);
    });

    it('says one field in the singular', function () {
        $declared = declaredFields([Genre::class], []);
        $declared = declaredFields([\Studiometa\Foehn\Translate\Tests\Support\Declared\Project::class], []);

        ($this->run)(['strict' => true], null, $declared);

        expect(translateCliMessages('error')[0])->toContain('3 fields have no translation mode.');
    });

    it('does not write the file with --check, and passes when the file is up to date', function () {
        ($this->run)([], null, ($this->complete)());
        translateCliMessages('success');
        wp_stub_reset();
        $GLOBALS['wp_stub_stylesheet_directory'] = $this->theme;

        ($this->run)(['check' => true], null, ($this->complete)());

        expect(translateCliMessages('error'))->toBe([]);
        expect(translateCliMessages('success'))->toBe([$this->theme . '/wpml-config.xml is up to date.']);
    });

    it('fails with --check when the file does not exist', function () {
        ($this->run)(['check' => true], null, ($this->complete)());

        expect(translateCliMessages('error'))->toBe([
            $this->theme . '/wpml-config.xml does not exist. Run "wp foehn-translate config" to write it.',
        ]);
        expect(file_exists($this->theme . '/wpml-config.xml'))->toBeFalse();
    });

    it('fails with --check when the file is out of date, and prints the difference', function () {
        ($this->run)([], null, ($this->complete)());
        $path = $this->theme . '/wpml-config.xml';
        file_put_contents($path, str_replace('action="copy">colour', 'action="translate">colour', (string) file_get_contents($path)));
        wp_stub_reset();
        $GLOBALS['wp_stub_stylesheet_directory'] = $this->theme;

        ($this->run)(['check' => true], null, ($this->complete)());

        expect(translateCliMessages('log'))->toBe([
            '- ' . '    <custom-term-field action="translate">colour</custom-term-field>',
            '+ ' . '    <custom-term-field action="copy">colour</custom-term-field>',
        ]);
        expect(translateCliMessages('error'))->toBe([
            $path . ' is out of date: 1 line to remove, 1 line to add. Run "wp foehn-translate config" to write it.',
        ]);
    });

    it('fails with --check when a field has no mode, even if the file is up to date', function () {
        ($this->run)();
        wp_stub_reset();
        $GLOBALS['wp_stub_stylesheet_directory'] = $this->theme;

        ($this->run)(['check' => true]);

        expect(translateCliMessages('error'))->toBe(['5 fields have no translation mode.']);
    });

    it('merges the base file next to the generated file, and warns about a field in both', function () {
        file_put_contents(
            $this->theme . '/wpml-config.base.xml',
            '<wpml-config><admin-texts><key name="blogname"/></admin-texts><custom-fields><custom-field action="copy">client</custom-field></custom-fields></wpml-config>',
        );

        ($this->run)();

        expect((string) file_get_contents($this->theme . '/wpml-config.xml'))->toContain('<key name="blogname"/>');
        expect(translateCliMessages('warning'))->toBe([
            'The base file and the declarations both have "client" in <custom-fields>. The declaration is used.',
        ]);
    });

    it('stops when the base file is not valid', function () {
        file_put_contents($this->theme . '/wpml-config.base.xml', '<broken>');

        ($this->run)();

        expect(translateCliMessages('error')[0])->toContain('The base file is not a valid wpml-config.xml');
        expect(file_exists($this->theme . '/wpml-config.xml'))->toBeFalse();
    });

    it('writes the file where TranslationConfig says, and makes the folder', function () {
        $config = new TranslationConfig(wpmlConfigFile: $this->directory . '/mu/config/wpml-config.xml');

        expect($config->wpmlBasePath())->toBe($this->directory . '/mu/config/wpml-config.base.xml');

        ($this->run)([], $config);

        expect(file_exists($this->directory . '/mu/config/wpml-config.xml'))->toBeTrue();
        expect(file_exists($this->theme . '/wpml-config.xml'))->toBeFalse();
    });

    it('fails when the folder cannot be made', function () {
        file_put_contents($this->directory . '/file', 'x');

        ($this->run)([], new TranslationConfig(wpmlConfigFile: $this->directory . '/file/sub/wpml-config.xml'));

        expect(translateCliMessages('error')[0])->toBe(sprintf('The folder %s does not exist and cannot be made.', $this->directory . '/file/sub'));
    });

    it('fails when the file cannot be written', function () {
        mkdir($this->directory . '/wpml-config.xml');

        ($this->run)([], new TranslationConfig(wpmlConfigFile: $this->directory . '/wpml-config.xml'));

        expect(translateCliMessages('error')[0])->toBe($this->directory . '/wpml-config.xml cannot be written.');
    });

    it('warns about a field group that cannot be read', function () {
        ($this->run)([], null, declaredFields([], [BrokenFields::class]));

        expect(translateCliMessages('warning')[0])->toContain('cannot be read');
    });

    it('limits the difference that --check prints', function () {
        file_put_contents($this->theme . '/wpml-config.xml', implode("\n", array_map(static fn(int $i): string => 'old line ' . $i, range(1, 30))));

        ($this->run)(['check' => true], null, ($this->complete)());

        expect(count(translateCliMessages('log')))->toBe(40);
        expect(translateCliMessages('error')[0])->toContain('30 lines to remove, 24 lines to add');
    });
});

describe('TranslationConfig', function () {
    it('writes wpml-config.xml in the folder of the active theme by default', function () {
        $GLOBALS['wp_stub_stylesheet_directory'] = '/themes/demo/';

        expect(new TranslationConfig()->wpmlConfigPath())->toBe('/themes/demo/wpml-config.xml');
        expect(new TranslationConfig()->wpmlBasePath())->toBe('/themes/demo/wpml-config.base.xml');
        expect(new TranslationConfig(wpmlConfigFile: '/mu/wpml-config.xml')->wpmlConfigPath())->toBe('/mu/wpml-config.xml');
    });
});
