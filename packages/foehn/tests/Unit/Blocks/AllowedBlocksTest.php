<?php

declare(strict_types=1);

use Studiometa\Foehn\Blocks\AllowedBlocks;
use Studiometa\Foehn\Config\AllowedBlocksConfig;

beforeEach(function () {
    wp_stub_reset();

    $GLOBALS['wp_stub_block_types'] = [
        'core/paragraph',
        'core/heading',
        'core/columns',
        'acf/hero',
        'acf/product-card',
        'acf/product-gallery',
        'theme/cta',
    ];

    $this->post = function (string $type = 'post', int $id = 1, ?string $template = null): WP_Post {
        $post = new WP_Post();
        $post->ID = $id;
        $post->post_type = $type;

        if ($template !== null) {
            $GLOBALS['wp_stub_post_meta'][$id]['_wp_page_template'] = $template;
        }

        return $post;
    };

    $this->context = fn(?WP_Post $post): WP_Block_Editor_Context => new WP_Block_Editor_Context(
        $post !== null ? ['post' => $post] : [],
    );
});

describe('AllowedBlocks', function () {
    it('adds the allowed_block_types_all filter with its two arguments', function () {
        new AllowedBlocks(new AllowedBlocksConfig())->register();

        $calls = wp_stub_get_calls('add_filter');

        expect($calls)->toHaveCount(1);
        expect($calls[0]['args']['hook'])->toBe('allowed_block_types_all');
        expect($calls[0]['args']['priority'])->toBe(10);
        expect($calls[0]['args']['acceptedArgs'])->toBe(2);
    });

    it('keeps the value of the filter when no list applies', function () {
        $blocks = new AllowedBlocks(new AllowedBlocksConfig());

        expect($blocks->filter(true, ($this->context)(($this->post)())))->toBeTrue();
        expect($blocks->filter(['core/paragraph'], ($this->context)(($this->post)())))->toBe(['core/paragraph']);
    });

    it('keeps the value of the filter in an editor with no post', function () {
        $blocks = new AllowedBlocks(new AllowedBlocksConfig(blocks: ['core/paragraph']));

        expect($blocks->filter(true, ($this->context)(null)))->toBeTrue();
    });

    it('keeps a value of another type, and a context of another type', function () {
        $blocks = new AllowedBlocks(new AllowedBlocksConfig(blocks: ['core/paragraph']));

        expect($blocks->filter(null, ($this->context)(null)))->toBeNull();
        expect($blocks->filter(true, null))->toBeTrue();
    });

    it('gives the global list to a post', function () {
        $blocks = new AllowedBlocks(new AllowedBlocksConfig(blocks: ['core/paragraph', 'acf/*']));

        expect($blocks->filter(true, ($this->context)(($this->post)())))->toBe([
            'core/paragraph',
            'acf/hero',
            'acf/product-card',
            'acf/product-gallery',
        ]);
    });

    it('gives the list of its post type to a post', function () {
        $blocks = new AllowedBlocks(new AllowedBlocksConfig(blocks: ['core/paragraph'], postTypes: ['product' => [
            'acf/product-*',
        ]]));

        expect($blocks->filter(true, ($this->context)(($this->post)('product'))))->toBe([
            'acf/product-card',
            'acf/product-gallery',
        ]);
    });

    it('gives the list of its page template to a post, by the file name without .php', function () {
        $blocks = new AllowedBlocks(new AllowedBlocksConfig(
            blocks: ['core/paragraph'],
            postTypes: ['page' => ['core/heading']],
            templates: ['page-landing' => ['acf/hero', 'core/columns'], 'templates/wide' => ['theme/cta']],
        ));

        expect($blocks->filter(true, ($this->context)(($this->post)('page', 2, 'page-landing.php'))))->toBe([
            'acf/hero',
            'core/columns',
        ]);
        expect($blocks->filter(true, ($this->context)(($this->post)('page', 3, 'templates/wide.php'))))->toBe([
            'theme/cta',
        ]);
        expect($blocks->filter(true, ($this->context)(($this->post)('page', 4, 'default'))))->toBe(['core/heading']);
    });

    it('allows no block with an empty list', function () {
        $blocks = new AllowedBlocks(new AllowedBlocksConfig(blocks: []));

        expect($blocks->filter(true, ($this->context)(($this->post)())))->toBe([]);
    });
});

describe('AllowedBlocks::resolve()', function () {
    it('keeps a block name as it is, registered or not', function () {
        expect(AllowedBlocks::resolve(['core/paragraph', 'plugin/missing'], []))->toBe([
            'core/paragraph',
            'plugin/missing',
        ]);
    });

    it('expands a pattern to the registered blocks it matches', function () {
        expect(AllowedBlocks::resolve(['core/*'], $GLOBALS['wp_stub_block_types']))->toBe([
            'core/paragraph',
            'core/heading',
            'core/columns',
        ]);
    });

    it('matches a pattern on the whole name', function () {
        expect(AllowedBlocks::resolve(['*/hero'], $GLOBALS['wp_stub_block_types']))->toBe(['acf/hero']);
        expect(AllowedBlocks::resolve(['cor*/para'], $GLOBALS['wp_stub_block_types']))->toBe([]);
    });

    it('reads the other characters of a pattern as they are', function () {
        expect(AllowedBlocks::resolve(['core/.*'], ['core/.x', 'core/paragraph']))->toBe(['core/.x']);
    });

    it('gives each block once', function () {
        expect(AllowedBlocks::resolve(['acf/hero', 'acf/*'], ['acf/hero', 'acf/cta']))->toBe(['acf/hero', 'acf/cta']);
    });
});
