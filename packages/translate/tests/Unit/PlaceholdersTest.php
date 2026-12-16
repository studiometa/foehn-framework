<?php

declare(strict_types=1);

use Studiometa\Foehn\Translate\Validation\Placeholders;

describe('Placeholders markers', function () {
    it('replaces each placeholder with a numbered marker, and puts them back', function () {
        [$protected, $map] = Placeholders::protect('Edition of %1$d, on %2$s paper, 100%% sure, {name}');

        expect($protected)->toBe('Edition of [[1]], on [[2]] paper, 100[[3]] sure, [[4]]');
        expect($map)->toBe([1 => '%1$d', 2 => '%2$s', 3 => '%%', 4 => '{name}']);
        expect(Placeholders::restore('Édition de [[1]], sur papier [[2]], 100[[3]] sûr, [[4]]', $map))->toBe(
            'Édition de %1$d, sur papier %2$s, 100%% sûr, {name}',
        );
    });

    it('puts the markers back when they moved or have spaces', function () {
        [, $map] = Placeholders::protect('%s of %s');

        expect(Placeholders::restore('[[ 2 ]] de [[1]]', $map))->toBe('%s de %s');
    });

    it('has nothing to protect in a text with no placeholder, or with a marker already', function () {
        expect(Placeholders::protect('Plain text'))->toBeNull();
        expect(Placeholders::protect('See [[1]] and %s'))->toBeNull();
    });

    it('gives null for a translation that lost a marker, has one twice, or has an unknown one', function (string $translation) {
        [, $map] = Placeholders::protect('%s and %s');

        expect(Placeholders::restore($translation, $map))->toBeNull();
    })->with(['lost' => 'Voir [[1]]', 'twice' => '[[1]] [[1]] [[2]]', 'unknown' => '[[1]] [[2]] [[3]]']);
});

describe('Placeholders samples', function () {
    it('puts a number in place of the only placeholder of a text', function () {
        expect(Placeholders::sample('%d minute read', 1))->toBe(['1 minute read', '%d']);
        expect(Placeholders::sample('%1$s results, 100%% sure', 2))->toBe(['2 results, 100%% sure', '%1$s']);
        expect(Placeholders::sample('Found {count} items', 2))->toBe(['Found 2 items', '{count}']);
    });

    it('has no sample for a text with no placeholder, with two, or with the number already', function () {
        expect(Placeholders::sample('One result', 1))->toBeNull();
        expect(Placeholders::sample('%1$d of %2$d', 1))->toBeNull();
        expect(Placeholders::sample('%d of 2 kinds', 2))->toBeNull();
    });

    it('puts the placeholder back in place of the number', function () {
        expect(Placeholders::unsample('2 minutes de lecture', '%d', 2))->toBe('%d minutes de lecture');
        expect(Placeholders::unsample('Série 2', '%d', 2))->toBe('Série %d');
    });

    it('gives null when the number is not there exactly once', function (string $translation) {
        expect(Placeholders::unsample($translation, '%d', 2))->toBeNull();
    })->with(['none' => 'des minutes', 'twice' => '2 minutes sur 2', 'part of a number' => '12 minutes']);
});
