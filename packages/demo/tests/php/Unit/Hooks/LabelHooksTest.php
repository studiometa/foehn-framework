<?php

declare(strict_types=1);

use Demo\Hooks\LabelHooks;
use Studiometa\Foehn\Attributes\AsFilter;

describe('LabelHooks', function () {
    it('filters the labels of each post type and taxonomy the front end names', function () {
        $hooks = [];

        foreach (new ReflectionClass(LabelHooks::class)->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ($method->getAttributes(AsFilter::class) as $attribute) {
                $hooks[] = $attribute->newInstance()->hook;
            }
        }

        expect($hooks)->toBe([
            'post_type_labels_post',
            'post_type_labels_page',
            'post_type_labels_project',
            'post_type_labels_place',
            'taxonomy_labels_project_category',
            'taxonomy_labels_place_type',
            'taxonomy_labels_venue_region',
        ]);
    });

    it('gives the name and the singular name in the theme text domain, and keeps the other labels', function () {
        $labels = new LabelHooks()->place((object) [
            'name' => 'Places',
            'singular_name' => 'Place',
            'add_new_item' => 'Add New Place',
        ]);

        expect($labels->name)->toBe('Venues');
        expect($labels->singular_name)->toBe('Venue');
        expect($labels->add_new_item)->toBe('Add New Place');
    });
});
