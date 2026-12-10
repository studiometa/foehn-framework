<?php

declare(strict_types=1);

use Studiometa\Foehn\Hooks\Cleanup\CleanHeadTags;

beforeEach(fn() => wp_stub_reset());

describe('CleanHeadTags', function () {
    it('removes wlwmanifest, rsd, shortlink and REST API link', function () {
        $hooks = new CleanHeadTags();
        $hooks->cleanup();

        $calls = wp_stub_get_calls('remove_action');
        $removed = array_map(fn(array $call) => $call['args']['hook'] . ':' . $call['args']['callback'], $calls);

        expect($removed)->toContain('wp_head:wlwmanifest_link');
        expect($removed)->toContain('wp_head:rsd_link');
        expect($removed)->toContain('wp_head:wp_shortlink_wp_head');
        expect($removed)->toContain('wp_head:rest_output_link_wp_head');
    });

    it('removes exactly 4 actions', function () {
        $hooks = new CleanHeadTags();
        $hooks->cleanup();

        expect(wp_stub_get_calls('remove_action'))->toHaveCount(4);
    });

    it('removes each tag at the priority core gives it', function () {
        new CleanHeadTags(tags: CleanHeadTags::EXTENDED)->cleanup();

        $removed = array_map(
            static fn(array $call): string => $call['args']['callback'] . ':' . $call['args']['priority'],
            wp_stub_get_calls('remove_action'),
        );

        expect($removed)->toBe([
            'wlwmanifest_link:10',
            'rsd_link:10',
            'wp_shortlink_wp_head:10',
            'rest_output_link_wp_head:10',
            'wp_generator:10',
            'feed_links:2',
            'feed_links_extra:3',
            'print_emoji_detection_script:7',
            'wp_oembed_add_discovery_links:10',
            'wp_resource_hints:2',
        ]);
    });

    it('removes only the tags it is given', function () {
        new CleanHeadTags(tags: ['rsd_link', 'wp_generator', 'rsd_link'])->cleanup();

        $removed = array_map(
            static fn(array $call): string => $call['args']['callback'],
            wp_stub_get_calls('remove_action'),
        );

        expect($removed)->toBe(['rsd_link', 'wp_generator']);
    });

    it('removes nothing with an empty list', function () {
        new CleanHeadTags(tags: [])->cleanup();

        expect(wp_stub_get_calls('remove_action'))->toBeEmpty();
    });

    it('keeps the default tags without options', function () {
        expect(new CleanHeadTags()->tags)->toBe(CleanHeadTags::DEFAULT);
        expect(array_diff(CleanHeadTags::EXTENDED, array_keys(CleanHeadTags::PRIORITIES)))->toBe([]);
    });

    it('refuses a tag it cannot remove', function () {
        expect(fn() => new CleanHeadTags(tags: ['rel_canonical']))
            ->toThrow(InvalidArgumentException::class, 'CleanHeadTags cannot remove rel_canonical');
    });

    it('refuses a tag that is not a string', function () {
        expect(fn() => new CleanHeadTags(tags: [42]))
            ->toThrow(InvalidArgumentException::class, '`tags[0]` must be a non-empty string, int given');
    });

    it('has AsAction attribute on init hook', function () {
        $method = new ReflectionMethod(CleanHeadTags::class, 'cleanup');
        $attributes = $method->getAttributes(\Studiometa\Foehn\Attributes\AsAction::class);

        expect($attributes)->toHaveCount(1);
        expect($attributes[0]->newInstance()->hook)->toBe('init');
    });
});
