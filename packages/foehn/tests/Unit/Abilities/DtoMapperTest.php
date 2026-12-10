<?php

declare(strict_types=1);

use Studiometa\Foehn\Abilities\DtoMapper;
use Studiometa\Foehn\Contracts\Arrayable;
use Tests\Fixtures\Abilities\Author;
use Tests\Fixtures\Abilities\Level;
use Tests\Fixtures\Abilities\Mood;
use Tests\Fixtures\Abilities\Priority;
use Tests\Fixtures\Abilities\SearchInput;
use Tests\Fixtures\Abilities\TaskInput;
use Tests\Fixtures\Abilities\TaskResult;

/**
 * @return array<string, mixed>
 */
function taskInputData(array $overrides = []): array
{
    return [
        'title' => 'Write the docs',
        'points' => '3',
        'ratio' => 0.5,
        'done' => false,
        'priority' => 'high',
        'author' => ['name' => 'Ada'],
        'tags' => ['docs', 'api'],
        'counts' => ['pages' => 2],
        'reviewers' => [['name' => 'Grace', 'email' => 'grace@example.com']],
        ...$overrides,
    ];
}

describe('DtoMapper::hydrate', function () {
    it('builds a DTO from the input, with nested DTOs, enums, lists and maps', function () {
        $input = DtoMapper::hydrate(TaskInput::class, taskInputData(['history' => ['low', 'high']]));

        expect($input)->toBeInstanceOf(TaskInput::class);
        expect($input->title)->toBe('Write the docs');
        expect($input->points)->toBe(3);
        expect($input->ratio)->toBe(0.5);
        expect($input->done)->toBeFalse();
        expect($input->priority)->toBe(Priority::High);
        expect($input->author)->toEqual(new Author('Ada'));
        expect($input->tags)->toBe(['docs', 'api']);
        expect($input->counts)->toBe(['pages' => 2]);
        expect($input->reviewers)->toEqual([new Author('Grace', 'grace@example.com')]);
        expect($input->history)->toBe([Priority::Low, Priority::High]);
    });

    it('reads a boolean from the query string of a GET run', function (mixed $value, bool $expected) {
        expect(DtoMapper::hydrate(TaskInput::class, taskInputData(['done' => $value]))->done)->toBe($expected);
    })->with([
        'string false' => ['false', false],
        'string 0' => ['0', false],
        'empty string' => ['', false],
        'string true' => ['true', true],
        'string 1' => ['1', true],
        'integer 0' => [0, false],
        'integer 1' => [1, true],
    ]);

    it('refuses a value that is not a boolean', function (mixed $value) {
        expect(fn() => DtoMapper::hydrate(TaskInput::class, taskInputData(['done' => $value])))
            ->toThrow(
                InvalidArgumentException::class,
                'The input for "Tests\Fixtures\Abilities\TaskInput::$done" is not a boolean.',
            );
    })->with([
        'word' => ['maybe'],
        'yes' => ['yes'],
        'off' => ['off'],
        'integer 2' => [2],
        'list' => [[true]],
    ]);

    it('takes the default of a value the input does not give', function () {
        $input = DtoMapper::hydrate(TaskInput::class, taskInputData());

        expect($input->note)->toBeNull();
        expect($input->level)->toBe(Level::One);
        expect($input->history)->toBe([]);
        expect($input->limit)->toBe(10);
    });

    it('reads an object as well as an array', function () {
        $input = DtoMapper::hydrate(SearchInput::class, (object) ['query' => 'acme']);

        expect($input->query)->toBe('acme');
        expect($input->limit)->toBe(5);
    });

    it('builds a DTO with only defaults from no input', function () {
        expect(DtoMapper::hydrate(SearchInput::class, null))->toEqual(new SearchInput());
    });

    it('refuses an input that has no value for a required parameter', function () {
        $data = taskInputData();
        unset($data['title']);

        expect(static fn() => DtoMapper::hydrate(TaskInput::class, $data))
            ->toThrow(InvalidArgumentException::class, 'The input has no value for "title", which is required.');
    });

    it('refuses a value that is not one of the values of the enum', function () {
        expect(static fn() => DtoMapper::hydrate(TaskInput::class, taskInputData(['priority' => 'urgent'])))
            ->toThrow(
                InvalidArgumentException::class,
                "The input gives 'urgent' for \"" . TaskInput::class . '::$priority", which is not one of its values.',
            );
    });

    it('refuses null for a value that is not nullable', function () {
        expect(static fn() => DtoMapper::hydrate(TaskInput::class, taskInputData(['points' => null])))
            ->toThrow(InvalidArgumentException::class, 'which is not nullable');
    });

    it('refuses a value of the wrong type', function () {
        expect(static fn() => DtoMapper::hydrate(TaskInput::class, taskInputData(['points' => 'many'])))
            ->toThrow(InvalidArgumentException::class, 'is not an integer');
    });
});

describe('DtoMapper::hydrate with null', function () {
    it('takes null for a value that is nullable', function () {
        $author = DtoMapper::hydrate(Author::class, ['name' => 'Ada', 'email' => null]);

        expect($author->email)->toBeNull();
    });
});

describe('DtoMapper::extract', function () {
    it('turns a DTO into arrays and the values of its enums', function () {
        $result = new TaskResult('Docs', Priority::Low, new Author('Ada'), ['docs']);

        expect(DtoMapper::extract($result))->toBe([
            'title' => 'Docs',
            'priority' => 'low',
            'author' => ['name' => 'Ada', 'email' => null],
            'tags' => ['docs'],
        ]);
    });

    it('uses toArray() of an Arrayable and jsonSerialize() of a JsonSerializable', function () {
        $arrayable = new class implements Arrayable {
            public function toArray(): array
            {
                return ['level' => Level::Two];
            }
        };
        $serializable = new class implements JsonSerializable {
            public function jsonSerialize(): mixed
            {
                return ['mood' => Mood::Happy];
            }
        };

        expect(DtoMapper::extract([$arrayable, $serializable]))->toBe([['level' => 2], ['mood' => 'Happy']]);
    });

    it('keeps scalar values', function () {
        expect(DtoMapper::extract('Acme'))->toBe('Acme');
        expect(DtoMapper::extract(null))->toBeNull();
    });
});
