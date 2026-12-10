<?php

declare(strict_types=1);

use Studiometa\Foehn\Abilities\DtoSchema;
use Studiometa\Foehn\Abilities\DtoType;
use Studiometa\Foehn\Abilities\UnsupportedDtoType;
use Tests\Fixtures\Abilities\BoolKeysInput;
use Tests\Fixtures\Abilities\MixedInput;
use Tests\Fixtures\Abilities\Node;
use Tests\Fixtures\Abilities\NotArrayDocInput;
use Tests\Fixtures\Abilities\Priority;
use Tests\Fixtures\Abilities\PureEnumInput;
use Tests\Fixtures\Abilities\SearchAbility;
use Tests\Fixtures\Abilities\TaskInput;
use Tests\Fixtures\Abilities\UnionInput;
use Tests\Fixtures\Abilities\UntypedArrayInput;
use Tests\Fixtures\Abilities\UntypedInput;

/**
 * The schema of a nested Author, as every test that reaches one expects it.
 *
 * @return array<string, mixed>
 */
function authorSchema(): array
{
    return [
        'type' => 'object',
        'properties' => [
            'name' => ['description' => 'The name the author signs with.', 'type' => 'string'],
            'email' => ['type' => ['string', 'null'], 'default' => null],
        ],
        'required' => ['name'],
        'additionalProperties' => false,
    ];
}

describe('DtoSchema', function () {
    beforeEach(function () {
        $this->schema = DtoSchema::ofClass(TaskInput::class);
        $this->properties = $this->schema['properties'];
    });

    it('describes a DTO as an object that refuses unknown keys', function () {
        expect($this->schema['type'])->toBe('object');
        expect($this->schema['additionalProperties'])->toBeFalse();
        expect(array_keys($this->properties))->toBe([
            'title',
            'points',
            'ratio',
            'done',
            'priority',
            'author',
            'tags',
            'counts',
            'reviewers',
            'note',
            'level',
            'history',
            'limit',
        ]);
    });

    it('requires the parameters with no default', function () {
        expect($this->schema['required'])->toBe([
            'title',
            'points',
            'ratio',
            'done',
            'priority',
            'author',
            'tags',
            'counts',
            'reviewers',
        ]);
    });

    it('maps the scalar types', function () {
        expect($this->properties['points'])->toBe(['type' => 'integer']);
        expect($this->properties['ratio'])->toBe(['type' => 'number']);
        expect($this->properties['done'])->toBe(['type' => 'boolean']);
    });

    it('reads the description from the docblock summary of the property, on one line', function () {
        expect($this->properties['title'])->toBe([
            'description' => 'The title of the task. Shown in listings.',
            'type' => 'string',
        ]);
    });

    it('reads the description from the text of the @param tag', function () {
        expect($this->properties['counts']['description'])->toBe('How many of each kind');
    });

    it('adds null to the type of a nullable value, and gives its default', function () {
        expect($this->properties['note'])->toBe(['type' => ['string', 'null'], 'default' => null]);
    });

    it('lists the values of a backed enum, with the JSON type of its backing type', function () {
        expect($this->properties['priority'])->toBe(['type' => 'string', 'enum' => ['low', 'high']]);
        expect($this->properties['level'])->toBe(['type' => 'integer', 'enum' => [1, 2], 'default' => 1]);
    });

    it('describes a nested DTO with its own constructor', function () {
        expect($this->properties['author'])->toBe(authorSchema());
    });

    it('reads the item type of a list from @var on the property', function () {
        expect($this->properties['tags'])->toBe(['type' => 'array', 'items' => ['type' => 'string']]);
    });

    it('reads T[] as a list', function () {
        expect($this->properties['history'])->toBe([
            'type' => 'array',
            'items' => ['type' => 'string', 'enum' => ['low', 'high']],
            'default' => [],
        ]);
    });

    it('reads array<string, T> as a map', function () {
        expect($this->properties['counts'])->toBe([
            'description' => 'How many of each kind',
            'type' => 'object',
            'additionalProperties' => ['type' => 'integer'],
        ]);
    });

    it('resolves a class of a docblock through the use imports of the file', function () {
        expect($this->properties['reviewers'])->toBe(['type' => 'array', 'items' => authorSchema()]);
    });

    it('gives a default value', function () {
        expect($this->properties['limit'])->toBe(['type' => 'integer', 'default' => 10]);
    });

    it('makes the schema of a return type from its @return tag', function () {
        $type = DtoType::ofReturn(new ReflectionMethod(SearchAbility::class, '__invoke'));

        expect(DtoSchema::ofType($type))->toBe(['type' => 'array', 'items' => ['type' => 'string']]);
    });

    it('adds null to the values of a nullable enum', function () {
        $type = new DtoType(DtoType::ENUM, nullable: true, class: Priority::class);

        expect(DtoSchema::ofType($type))->toBe(['type' => ['string', 'null'], 'enum' => ['low', 'high', null]]);
    });
});

describe('DtoSchema refusals', function () {
    it('refuses a type that JSON Schema cannot describe, and names the property', function (
        string $class,
        string $message,
    ) {
        expect(static fn() => DtoSchema::ofClass($class))->toThrow(UnsupportedDtoType::class, $message);
    })->with([
        'mixed' => [MixedInput::class, MixedInput::class . '::$value is `mixed`, which has no JSON Schema'],
        'array with no item type' => [
            UntypedArrayInput::class,
            UntypedArrayInput::class . '::$ids is `array` with no item type. Add `@var list<string>`',
        ],
        'no type' => [UntypedInput::class, UntypedInput::class . '::$value has no type'],
        'a union' => [UnionInput::class, 'a union or intersection type'],
        'a pure enum' => [PureEnumInput::class, 'which has no values. Make it a backed enum'],
        'keys that are not int or string' => [BoolKeysInput::class, 'whose keys are `bool`'],
        'a docblock that is not an array' => [NotArrayDocInput::class, 'its docblock gives `string`'],
        'a DTO that contains itself' => [Node::class, Node::class . ' contains itself'],
    ]);
});
