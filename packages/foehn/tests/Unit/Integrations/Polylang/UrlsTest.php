<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Studiometa\Foehn\Discovery\RewriteRuleDiscovery;
use Studiometa\Foehn\Integrations\Polylang\HomeUrl;
use Studiometa\Foehn\Integrations\Polylang\Polylang;
use Tempest\Container\GenericContainer;
use Tests\Fixtures\RewriteRuleFixture;

beforeEach(function () {
    wp_stub_reset();
    $GLOBALS['pll_stub_languages'] = ['fr' => 'Français', 'en' => 'English', 'de' => 'Deutsch'];
    $GLOBALS['polylang'] = (object) [
        'options' => ['force_lang' => 1, 'hide_default' => true, 'rewrite' => true],
    ];
});

afterEach(function () {
    unset($GLOBALS['pll_stub_languages'], $GLOBALS['polylang']);
});

describe('Polylang::localizedRewriteRules', function () {
    it('copies a rule under the prefix of each language that has one', function () {
        expect(Polylang::localizedRewriteRules('^team/?$', 'index.php?foehn_route=team'))->toBe([
            ['regex' => '^en/team/?$', 'query' => 'index.php?lang=en&foehn_route=team'],
            ['regex' => '^de/team/?$', 'query' => 'index.php?lang=de&foehn_route=team'],
        ]);
    });

    it('includes the default language when its prefix is shown', function () {
        $GLOBALS['polylang']->options['hide_default'] = false;

        expect(Polylang::localizedRewriteRules('^team/?$', 'index.php?foehn_route=team'))->toHaveCount(3);
    });

    it('gives nothing when the language is not a directory of the URL', function () {
        $GLOBALS['polylang']->options['force_lang'] = 3;

        expect(Polylang::localizedRewriteRules('^team/?$', 'index.php?foehn_route=team'))->toBe([]);
    });

    it('registers the copies with the rules of the project', function () {
        $discovery = new RewriteRuleDiscovery(new GenericContainer(), new DiscoveryProblems());
        discoverFixture($discovery, RewriteRuleFixture::class);
        $discovery->apply();

        expect(array_map(
            static fn(array $call): string => $call['args']['regex'],
            wp_stub_get_calls('add_rewrite_rule'),
        ))->toBe(['^webhook/stripe/?$', '^en/webhook/stripe/?$', '^de/webhook/stripe/?$']);
    });
});

describe('HomeUrl', function () {
    it('lets Polylang filter the home URL for the theme and for Timber', function () {
        $list = new HomeUrl()->allow([['function' => 'wp_nav_menu']]);
        $files = array_column($list, 'file');

        expect($list[0])->toBe(['function' => 'wp_nav_menu']);
        expect($files)->toContain(dirname((string) new ReflectionClass(Timber\Timber::class)->getFileName()));
    });
});
