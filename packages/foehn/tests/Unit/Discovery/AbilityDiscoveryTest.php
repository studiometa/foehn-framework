<?php

declare(strict_types=1);

use Studiometa\Foehn\Abilities\DtoSchema;
use Studiometa\Foehn\Attributes\AsAbility;
use Studiometa\Foehn\Discovery\AbilityDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Tests\Fixtures\Abilities\BadNameAbility;
use Tests\Fixtures\Abilities\CreateTaskAbility;
use Tests\Fixtures\Abilities\MixedInputAbility;
use Tests\Fixtures\Abilities\NoInvokeAbility;
use Tests\Fixtures\Abilities\ScalarParameterAbility;
use Tests\Fixtures\Abilities\SearchAbility;
use Tests\Fixtures\Abilities\SearchInput;
use Tests\Fixtures\Abilities\SiteNameAbility;
use Tests\Fixtures\Abilities\TaskInput;
use Tests\Fixtures\Abilities\TaskResult;
use Tests\Fixtures\Abilities\TwoParametersAbility;
use Tests\Fixtures\Abilities\UntypedArrayAbility;
use Tests\Fixtures\Abilities\UntypedArrayOutputAbility;
use Tests\Fixtures\NoAttributeFixture;

/**
 * Discover the fixtures, apply, and run the `wp_abilities_api_init` callback as
 * WordPress does. Returns the arguments of each wp_register_ability() call, by name.
 *
 * @param list<class-string> $fixtures
 * @return array<string, array<string, mixed>>
 */
function registeredAbilities(array $fixtures): array
{
    $discovery = new AbilityDiscovery(new DiscoveryProblems());

    foreach ($fixtures as $fixture) {
        discoverFixture($discovery, $fixture);
    }

    $discovery->apply();

    $actions = wp_stub_get_calls('add_action');

    expect($actions)->toHaveCount(1);
    expect($actions[0]['args']['hook'])->toBe('wp_abilities_api_init');

    $actions[0]['args']['callback']();

    $registered = [];

    foreach (wp_stub_get_calls('wp_register_ability') as $call) {
        $registered[$call['args']['name']] = $call['args']['args'];
    }

    return $registered;
}

beforeEach(function () {
    wp_stub_reset();
    bootTestContainer();
});

afterEach(fn() => tearDownTestContainer());

describe('AbilityDiscovery discover', function () {
    it('records the attribute, the class and the schemas', function () {
        $discovery = new AbilityDiscovery(new DiscoveryProblems());
        discoverFixture($discovery, CreateTaskAbility::class);

        $items = iterator_to_array($discovery->getItems(), false);

        expect($items)->toHaveCount(1);
        expect($items[0]['attribute'])->toBeInstanceOf(AsAbility::class);
        expect($items[0]['className'])->toBe(CreateTaskAbility::class);
        expect($items[0]['inputClass'])->toBe(TaskInput::class);
        expect($items[0]['inputSchema'])->toBe(DtoSchema::ofClass(TaskInput::class));
        expect($items[0]['outputSchema'])->toBe(DtoSchema::ofClass(TaskResult::class));
    });

    it('ignores a class without the attribute', function () {
        $discovery = new AbilityDiscovery(new DiscoveryProblems());
        discoverFixture($discovery, NoAttributeFixture::class);

        expect($discovery->getItems())->toHaveCount(0);
    });

    it('restores the items unchanged through a cache file', function () {
        $discovery = new AbilityDiscovery(new DiscoveryProblems());
        discoverFixture($discovery, CreateTaskAbility::class);

        $restored = restoreThroughCacheFile($discovery, new AbilityDiscovery(new DiscoveryProblems()));

        expect(iterator_to_array($restored->getItems(), false))
            ->toEqual(iterator_to_array($discovery->getItems(), false));
    });

    it('keeps the annotations of the attribute through a cache file', function () {
        $discovery = new AbilityDiscovery(new DiscoveryProblems());
        discoverFixture($discovery, SiteNameAbility::class);

        $restored = restoreThroughCacheFile($discovery, new AbilityDiscovery(new DiscoveryProblems()));
        /** @var AsAbility $attribute */
        $attribute = iterator_to_array($restored->getItems(), false)[0]['attribute'];

        expect($attribute->readonly)->toBeTrue();
        expect($attribute->destructive)->toBeNull();
        expect($attribute->idempotent)->toBeTrue();
    });

    it('reports a class it cannot register, and skips it', function (string $fixture, string $reason, string $fix) {
        $problems = rejectedProblems(
            static fn(DiscoveryProblems $problems): AbilityDiscovery => new AbilityDiscovery($problems),
            $fixture,
        );

        expect($problems)->toHaveCount(1);
        expect($problems[0]['attribute'])->toBe('#[AsAbility]');
        expect($problems[0]['reason'])->toContain($reason);
        expect($problems[0]['fix'])->toContain($fix);
    })->with([
        'a name WordPress refuses' => [
            BadNameAbility::class,
            'has the name "Test/Bad Name", which WordPress refuses',
            'Use `namespace/name`',
        ],
        'no __invoke()' => [NoInvokeAbility::class, 'has no public __invoke() method', 'public __invoke()'],
        'a scalar parameter' => [
            ScalarParameterAbility::class,
            'has an __invoke() parameter that is not typed with a class',
            'input DTO class',
        ],
        'two parameters' => [TwoParametersAbility::class, 'with 2 parameters instead of one', 'input DTO class'],
        'a mixed input' => [
            MixedInputAbility::class,
            'has an input or output that JSON Schema cannot describe',
            'MixedInput::$value is `mixed`',
        ],
        'an array input with no item type' => [
            UntypedArrayAbility::class,
            'has an input or output that JSON Schema cannot describe',
            'UntypedArrayInput::$ids is `array` with no item type',
        ],
        'an array output with no item type' => [
            UntypedArrayOutputAbility::class,
            'has an input or output that JSON Schema cannot describe',
            'UntypedArrayOutputAbility::__invoke() is `array` with no item type. Add `@return list<string>`',
        ],
    ]);
});

describe('AbilityDiscovery apply', function () {
    it('registers each ability on wp_abilities_api_init, with its attribute and schemas', function () {
        $abilities = registeredAbilities([CreateTaskAbility::class]);
        $arguments = $abilities['test/create-task'];

        expect($arguments['label'])->toBe('Create a task');
        expect($arguments['description'])->toBe('Creates a task and returns it.');
        expect($arguments['category'])->toBe('site');
        expect($arguments['input_schema'])->toBe(DtoSchema::ofClass(TaskInput::class));
        expect($arguments['output_schema'])->toBe(DtoSchema::ofClass(TaskResult::class));
        expect($arguments['execute_callback'])->toBeCallable();
    });

    it('checks the capability of the attribute in the permission callback', function () {
        $permission = registeredAbilities([CreateTaskAbility::class])['test/create-task']['permission_callback'];

        expect($permission())->toBeFalse();

        $GLOBALS['wp_stub_user_can']['publish_posts'] = true;

        expect($permission())->toBeTrue();
        expect(array_column(array_column(wp_stub_get_calls('current_user_can'), 'args'), 'capability'))->toBe([
            'publish_posts',
            'publish_posts',
        ]);
    });

    it('sets meta.public, and meta.show_in_rest on WordPress 7.0', function (
        string $version,
        array $public,
        array $private,
    ) {
        $GLOBALS['wp_stub_wp_version'] = $version;

        $abilities = registeredAbilities([CreateTaskAbility::class, SearchAbility::class]);

        expect($abilities['test/create-task']['meta'])->toBe($public);
        expect($abilities['test/search']['meta'])->toBe($private);
    })->with([
        'WordPress 7.0' => [
            '7.0.2',
            ['public' => true, 'show_in_rest' => true],
            ['public' => false, 'show_in_rest' => false],
        ],
        'WordPress 7.1' => ['7.1', ['public' => true], ['public' => false]],
        'WordPress 7.2' => ['7.2-beta1', ['public' => true], ['public' => false]],
    ]);

    it('writes the annotations that the attribute sets to meta.annotations, and no others', function () {
        $GLOBALS['wp_stub_wp_version'] = '7.1';

        $abilities = registeredAbilities([CreateTaskAbility::class, SiteNameAbility::class]);

        expect($abilities['test/create-task']['meta'])->not->toHaveKey('annotations');
        expect($abilities['test/site-name']['meta'])->toBe([
            'public' => false,
            'annotations' => ['readonly' => true, 'idempotent' => true],
        ]);
    });

    it('runs the ability with the input as a DTO, and returns the output as JSON values', function () {
        $execute = registeredAbilities([CreateTaskAbility::class])['test/create-task']['execute_callback'];

        $output = $execute([
            'title' => 'Docs',
            'points' => 1,
            'ratio' => 1.0,
            'done' => true,
            'priority' => 'low',
            'author' => ['name' => 'Ada'],
            'tags' => ['docs'],
            'counts' => [],
            'reviewers' => [],
        ]);

        expect($output)->toBe([
            'title' => 'Docs',
            'priority' => 'low',
            'author' => ['name' => 'Ada', 'email' => null],
            'tags' => ['docs'],
        ]);
    });

    it('returns a WP_Error for an input that cannot become the DTO', function () {
        $execute = registeredAbilities([CreateTaskAbility::class])['test/create-task']['execute_callback'];

        $output = $execute(['title' => 'Docs']);

        expect($output)->toBeInstanceOf(WP_Error::class);
        expect($output->code)->toBe('foehn_ability_invalid_input');
        expect($output->get_error_message())->toBe('The input has no value for "points", which is required.');
    });

    it('defaults to an empty object when the input DTO requires nothing', function () {
        $arguments = registeredAbilities([SearchAbility::class])['test/search'];

        expect($arguments['input_schema']['default'])->toBe([]);
        expect($arguments['execute_callback'](null))->toBe(['', '', '', '', '']);
        expect($arguments['execute_callback'](['query' => 'acme', 'limit' => 2]))->toBe(['acme', 'acme']);
    });

    it('registers an ability with no input without an input schema', function () {
        $arguments = registeredAbilities([SiteNameAbility::class])['test/site-name'];

        expect($arguments)->not->toHaveKey('input_schema');
        expect($arguments['output_schema'])->toBe(['type' => 'string']);
        expect($arguments['category'])->toBe('user');
        expect($arguments['execute_callback']())->toBe('Acme');
    });

    it('takes the instance from the container', function () {
        $container = bootTestContainer();
        $container->singleton(SearchAbility::class, new class {
            public function __invoke(SearchInput $input): array
            {
                return ['from the container'];
            }
        });

        $execute = registeredAbilities([SearchAbility::class])['test/search']['execute_callback'];

        expect($execute([]))->toBe(['from the container']);
    });
});
