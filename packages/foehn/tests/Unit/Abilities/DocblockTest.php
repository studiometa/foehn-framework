<?php

declare(strict_types=1);

use Studiometa\Foehn\Abilities\Docblock;
use Studiometa\Foehn\Abilities\DtoSchema;
use Tests\Fixtures\Abilities\Author;
use Tests\Fixtures\Abilities\GroupedImportsInput;
use Tests\Fixtures\Abilities\Priority;

describe('Docblock::tagType', function () {
    it('reads a type that ends the docblock', function () {
        expect(Docblock::tagType('@var list<int>', '@var'))->toBe('list<int>');
    });

    it('gives null for a tag with no type', function () {
        expect(Docblock::tagType('@var', '@var'))->toBeNull();
    });
});

describe('Docblock::resolveClass', function () {
    it('keeps a fully qualified name, without its leading backslash', function () {
        $context = new ReflectionClass(GroupedImportsInput::class);

        expect(Docblock::resolveClass('\\Acme\\Event', $context))->toBe('Acme\\Event');
    });

    it('keeps the name as it is when there is no class to read imports from', function () {
        expect(Docblock::resolveClass('Event', null))->toBe('Event');
    });

    it('keeps the name of a class that has no file and no namespace', function () {
        expect(Docblock::resolveClass('Event', new ReflectionClass(ArrayObject::class)))->toBe('Event');
    });

    it('resolves the members of a group import, with their aliases', function () {
        $context = new ReflectionClass(GroupedImportsInput::class);

        expect(Docblock::resolveClass('Writer', $context))->toBe(Author::class);
        expect(Docblock::resolveClass('Urgency', $context))->toBe(Priority::class);
    });

    it('skips a member of a group import that it cannot read', function () {
        $context = new ReflectionClass(GroupedImportsInput::class);

        expect(Docblock::resolveClass('Rank', $context))->toBe('Tests\\Fixtures\\Abilities\\Rank');
    });

    it('makes the schema of a DTO whose types come from group imports', function () {
        $properties = DtoSchema::ofClass(GroupedImportsInput::class)['properties'];

        expect($properties['authors']['items']['properties'])->toHaveKeys(['name', 'email']);
        expect($properties['priorities']['items'])->toBe(['type' => 'string', 'enum' => ['low', 'high']]);
        expect($properties['level'])->toBe(['type' => 'integer', 'enum' => [1, 2], 'default' => 1]);
    });
});
