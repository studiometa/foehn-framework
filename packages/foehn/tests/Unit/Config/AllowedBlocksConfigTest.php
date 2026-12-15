<?php

declare(strict_types=1);

use Studiometa\Foehn\Config\AllowedBlocksConfig;

describe('AllowedBlocksConfig', function () {
    it('allows all the blocks by default', function () {
        expect(new AllowedBlocksConfig()->for('post'))->toBeNull();
        expect(new AllowedBlocksConfig()->for('page', 'page-landing'))->toBeNull();
    });

    it('gives the global list to a post type with no list', function () {
        $config = new AllowedBlocksConfig(blocks: ['core/paragraph']);

        expect($config->for('post'))->toBe(['core/paragraph']);
        expect($config->for('page', 'page-landing'))->toBe(['core/paragraph']);
    });

    it('replaces the global list with the list of the post type', function () {
        $config = new AllowedBlocksConfig(blocks: ['core/paragraph'], postTypes: ['product' => ['acf/*']]);

        expect($config->for('product'))->toBe(['acf/*']);
        expect($config->for('post'))->toBe(['core/paragraph']);
    });

    it('gives a list to a post type with no global list', function () {
        $config = new AllowedBlocksConfig(postTypes: ['product' => ['acf/*']]);

        expect($config->for('product'))->toBe(['acf/*']);
        expect($config->for('post'))->toBeNull();
    });

    it('replaces the other lists with the list of the page template', function () {
        $config = new AllowedBlocksConfig(
            blocks: ['core/paragraph'],
            postTypes: ['page' => ['core/heading']],
            templates: ['page-landing' => ['acf/hero']],
        );

        expect($config->for('page', 'page-landing'))->toBe(['acf/hero']);
        expect($config->for('page', 'page-wide'))->toBe(['core/heading']);
        expect($config->for('page'))->toBe(['core/heading']);
    });

    it('allows no block with an empty list', function () {
        $config = new AllowedBlocksConfig(blocks: ['core/paragraph'], templates: ['page-empty' => []]);

        expect($config->for('page', 'page-empty'))->toBe([]);
    });
});
