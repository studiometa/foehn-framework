<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsTwigExtension;
use Studiometa\Foehn\Views\Twig\LanguagesExtension;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

use function Studiometa\Foehn\languages;

describe('LanguagesExtension', function () {
    beforeEach(function () {
        wp_stub_reset();
        $GLOBALS['pll_stub_languages'] = ['en' => 'English', 'fr' => 'Français', 'de' => 'Deutsch'];
        $GLOBALS['pll_stub_current'] = 'en';
        $GLOBALS['pll_stub_switcher_urls'] = [
            'en' => 'http://example.com/projects/',
            'fr' => 'http://example.com/fr/projects/',
        ];
    });

    it('is discovered, so templates can use its function', function () {
        expect(new ReflectionClass(LanguagesExtension::class)->getAttributes(AsTwigExtension::class))->toHaveCount(1);
    });

    it('gives each language, the same page in it or the home page of the language', function () {
        expect(languages())->toBe([
            [
                'code' => 'en',
                'name' => 'English',
                'url' => 'http://example.com/projects/',
                'current' => true,
                'translated' => true,
            ],
            [
                'code' => 'fr',
                'name' => 'Français',
                'url' => 'http://example.com/fr/projects/',
                'current' => false,
                'translated' => true,
            ],
            [
                'code' => 'de',
                'name' => 'Deutsch',
                'url' => 'http://example.com/de/',
                'current' => false,
                'translated' => false,
            ],
        ]);
    });

    it('gives nothing on a site with one language', function () {
        $GLOBALS['pll_stub_languages'] = [];

        expect(languages())->toBe([]);
    });

    it('gives the switcher to a template', function () {
        $twig = new Environment(new ArrayLoader([
            'switcher' => '{% for item in languages() %}[{{ item.code }}|{{ item.url }}|{{ item.current ? 1 : 0 }}|{{ item.translated ? 1 : 0 }}]{% endfor %}',
        ]));
        $twig->addExtension(new LanguagesExtension());

        expect($twig->render('switcher'))
            ->toBe(
                '[en|http://example.com/projects/|1|1][fr|http://example.com/fr/projects/|0|1][de|http://example.com/de/|0|0]',
            );
    });
});
