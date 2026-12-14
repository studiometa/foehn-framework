<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\PageCacheConfig;
use Studiometa\Foehn\Config\SpeculationEagerness;
use Studiometa\Foehn\PageCache\SpeculationRules;

beforeEach(function () {
    wp_stub_reset();
    putenv(SpeculationRules::OVERRIDE);
});

afterEach(function () {
    putenv(SpeculationRules::OVERRIDE);
});

describe('SpeculationRules', function () {
    it('filters the configuration early, so a plugin on the default priority wins', function () {
        new SpeculationRules(SpeculationEagerness::Moderate)->register();
        $calls = array_values(array_filter(
            array_column(wp_stub_get_calls('add_filter'), 'args'),
            static fn(array $call): bool => $call['hook'] === 'wp_speculation_rules_configuration',
        ));

        expect($calls)->toHaveCount(1);
        expect($calls[0]['priority'])->toBe(0);
    });

    it('replaces the auto eagerness of WordPress', function () {
        $rules = new SpeculationRules(SpeculationEagerness::Moderate);

        expect($rules->configure(['mode' => 'auto', 'eagerness' => 'auto']))->toBe([
            'mode' => 'auto',
            'eagerness' => 'moderate',
        ]);
    });

    it('keeps an eagerness that something else set', function () {
        $rules = new SpeculationRules(SpeculationEagerness::Moderate);

        expect($rules->configure(['mode' => 'auto', 'eagerness' => 'eager']))->toBe([
            'mode' => 'auto',
            'eagerness' => 'eager',
        ]);
    });

    it('keeps speculative loading off', function () {
        expect(new SpeculationRules(SpeculationEagerness::Moderate)->configure(null))->toBeNull();
    });

    it('keeps the default that the environment variable of WordPress sets', function () {
        putenv(SpeculationRules::OVERRIDE . '=conservative');

        expect(new SpeculationRules(SpeculationEagerness::Moderate)->configure([
            'mode' => 'auto',
            'eagerness' => 'auto',
        ]))->toBe(['mode' => 'auto', 'eagerness' => 'auto']);
    });

    it('is moderate by default in the page cache configuration', function () {
        expect(new PageCacheConfig()->speculationEagerness)->toBe(SpeculationEagerness::Moderate);
    });
});
