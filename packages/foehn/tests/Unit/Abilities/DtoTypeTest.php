<?php

declare(strict_types=1);

use Studiometa\Foehn\Abilities\DtoSchema;
use Studiometa\Foehn\Abilities\DtoType;
use Studiometa\Foehn\Abilities\UnsupportedDtoType;
use Tests\Fixtures\Abilities\Mood;

/**
 * Methods whose return types cover the docblock types DtoType reads.
 */
function dtoTypeReturns(): object
{
    return new class {
        public function untyped()
        {
            return null;
        }

        public function nothing(): void {}

        /** @return ?list<int> */
        public function shortNullable(): array
        {
            return [];
        }

        /** @return list<int>|null */
        public function unionNullable(): array
        {
            return [];
        }

        /** @return array<int, string> */
        public function intKeys(): array
        {
            return [];
        }

        /** @return list<true> */
        public function trueItems(): array
        {
            return [];
        }

        /** @return list<int>|list<string> */
        public function union(): array
        {
            return [];
        }

        /** @return iterable<int> */
        public function iterableGeneric(): array
        {
            return [];
        }

        /** @return list<array> */
        public function vagueItems(): array
        {
            return [];
        }

        /** @return list<callable> */
        public function callableItems(): array
        {
            return [];
        }

        /** @return list<UnknownThing> */
        public function unknownItems(): array
        {
            return [];
        }
    };
}

function dtoReturnType(string $method): ?DtoType
{
    return DtoType::ofReturn(new ReflectionMethod(dtoTypeReturns(), $method));
}

describe('DtoType::ofReturn', function () {
    it('gives no type for a method with no return type or a void one', function () {
        expect(dtoReturnType('untyped'))->toBeNull();
        expect(dtoReturnType('nothing'))->toBeNull();
    });

    it('reads a nullable docblock type, with ? or with |null', function (string $method) {
        expect(DtoSchema::ofType(dtoReturnType($method)))->toBe([
            'type' => ['array', 'null'],
            'items' => ['type' => 'integer'],
        ]);
    })->with(['shortNullable', 'unionNullable']);

    it('reads array<int, T> as a list', function () {
        expect(DtoSchema::ofType(dtoReturnType('intKeys')))->toBe(['type' => 'array', 'items' => ['type' => 'string']]);
    });

    it('reads true and false as booleans', function () {
        expect(DtoSchema::ofType(dtoReturnType('trueItems')))->toBe([
            'type' => 'array',
            'items' => ['type' => 'boolean'],
        ]);
    });

    it('refuses a docblock type that JSON Schema cannot describe', function (string $method, string $message) {
        expect(static fn() => dtoReturnType($method))->toThrow(UnsupportedDtoType::class, $message);
    })->with([
        'a union' => ['union', 'a union. Give it one type, or one type and null.'],
        'a generic that is not an array' => ['iterableGeneric', 'which has no JSON Schema. Use `list<T>`'],
        'items with no item type' => ['vagueItems', 'the type `array`, which says nothing about its contents'],
        'items with no JSON type' => ['callableItems', 'the type `callable`, which has no JSON Schema'],
        'items of a class that does not exist' => ['unknownItems', 'the type `UnknownThing`, which is not a class'],
    ]);
});

describe('DtoType', function () {
    it('has no class for a scalar type', function () {
        expect(static fn() => new DtoType(DtoType::STRING)->className())
            ->toThrow(LogicException::class, 'A DTO type of kind "string" has no class.');
    });

    it('lists no values for an enum that has no backing values', function () {
        expect(new DtoType(DtoType::ENUM, class: Mood::class)->enumValues())->toBe([]);
    });
});
