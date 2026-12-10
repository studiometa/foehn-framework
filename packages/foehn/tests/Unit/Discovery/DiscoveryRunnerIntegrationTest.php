<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsAction;
use Studiometa\Foehn\Config\FoehnConfig;
use Studiometa\Foehn\Discovery\DiscoveryFingerprint;
use Studiometa\Foehn\Discovery\DiscoveryLocations;
use Studiometa\Foehn\Discovery\DiscoveryPhase;
use Studiometa\Foehn\Discovery\DiscoveryRunner;
use Studiometa\Foehn\Discovery\HookDiscovery;
use Studiometa\Foehn\Hooks\Cleanup\CleanHeadTags;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Tempest\Container\Container;
use Tempest\Container\GenericContainer;
use Tempest\Discovery\DiscoveryCache;
use Tempest\Discovery\DiscoveryCacheStrategy;
use Tempest\Discovery\DiscoveryConfig;
use Tempest\Discovery\DiscoveryDiscovery;
use Tempest\Discovery\DiscoveryItems;
use Tests\Fixtures\HookFixture;
use Tests\Fixtures\MenuFixture;

/**
 * Write a cache entry holding one discovered hook, with the fingerprint of the code.
 *
 * Two discoveries have to be in it. Which discovery classes exist is itself
 * discovered, so an entry without DiscoveryDiscovery's own items names no
 * discovery to restore — and Tempest treats a location whose entry is missing any
 * of them as unusable and scans it instead.
 */
function seedDiscoveryCache(
    DiscoveryCache $cache,
    ArrayAdapter $pool,
    string $hookClass = HookFixture::class,
    string $methodName = 'onInit',
    ?string $fingerprint = null,
): void {
    $location = testDiscoveryLocation();

    $classes = new DiscoveryDiscovery(new DiscoveryConfig());
    $classes->setItems(new DiscoveryItems()->addForLocation($location, [HookDiscovery::class]));

    $hooks = new HookDiscovery(createTestContainer());
    $hooks->setItems(new DiscoveryItems()->addForLocation($location, [
        [
            'attribute' => new AsAction('init'),
            'className' => $hookClass,
            'methodName' => $methodName,
        ],
    ]));

    $cache->store($location, [$classes, $hooks]);

    $pool->save($pool->getItem(DiscoveryFingerprint::KEY)->set(
        $fingerprint ?? new DiscoveryFingerprint(new DiscoveryLocations(testAppPath()))->value(),
    ));
}

function createTestContainer(): GenericContainer
{
    $container = new GenericContainer();
    $container->singleton(Container::class, fn() => $container);

    return $container;
}

describe('DiscoveryRunner integration', function () {
    beforeEach(fn() => wp_stub_reset());

    it('hasRun returns false by default for all phases', function () {
        $runner = testDiscoveryRunner(createTestContainer());

        expect($runner->hasRun(DiscoveryPhase::Early))->toBeFalse();
        expect($runner->hasRun(DiscoveryPhase::Main))->toBeFalse();
        expect($runner->hasRun(DiscoveryPhase::Late))->toBeFalse();
    });

    it('finds no discovery at all outside a scanned location', function () {
        // The temporary app path sits outside any Composer project, so the only
        // location is the app directory itself. The discoveries live in the
        // framework package, which is not among them — and nothing lists them.
        expect(testDiscoveryRunner(createTestContainer())->getDiscoveries())->toBe([]);
    });

    it('registers nothing when no app path is given', function () {
        $runner = testDiscoveryRunner(createTestContainer());

        $runner->runEarlyDiscoveries();

        expect(wp_stub_get_calls('add_action'))->toBeEmpty();
    });

    it('early phase is idempotent', function () {
        $runner = testDiscoveryRunner(createTestContainer());

        $runner->runEarlyDiscoveries();
        $runner->runEarlyDiscoveries();

        expect($runner->hasRun(DiscoveryPhase::Early))->toBeTrue();
    });

    it('restores items from a warm cache instead of scanning', function () {
        $pool = new ArrayAdapter();
        $cache = new DiscoveryCache(DiscoveryCacheStrategy::FULL, $pool);

        seedDiscoveryCache($cache, $pool);

        $runner = new DiscoveryRunner(createTestContainer(), $cache, $pool, new DiscoveryLocations(testAppPath()));
        $runner->runEarlyDiscoveries();

        /** @var HookDiscovery $hooks */
        $hooks = $runner->getDiscoveries()[HookDiscovery::class];

        // Nothing lives in the app directory, so neither the discovery class nor its
        // item can have come from a scan — and the item was applied like any
        // scanned one.
        expect($hooks->getItems())->toHaveCount(1);
        expect(wp_stub_get_calls('add_action'))->toHaveCount(1);
    });

    it('sorts the items that a warm cache restores by class name', function () {
        // A cache written before the items were sorted, or by another version,
        // replays its own order. The runner sorts again after the restore.
        $pool = new ArrayAdapter();
        $cache = new DiscoveryCache(DiscoveryCacheStrategy::FULL, $pool);
        $location = testDiscoveryLocation();

        $classes = new DiscoveryDiscovery(new DiscoveryConfig());
        $classes->setItems(new DiscoveryItems()->addForLocation($location, [HookDiscovery::class]));

        $hooks = new HookDiscovery(createTestContainer());
        $hooks->setItems(new DiscoveryItems()->addForLocation($location, [
            ['attribute' => new AsAction('init'), 'className' => MenuFixture::class, 'methodName' => 'onInit'],
            ['attribute' => new AsAction('init'), 'className' => HookFixture::class, 'methodName' => 'onInit'],
        ]));

        $cache->store($location, [$classes, $hooks]);
        new DiscoveryFingerprint(new DiscoveryLocations(testAppPath()))->save($pool);

        $runner = new DiscoveryRunner(createTestContainer(), $cache, $pool, new DiscoveryLocations(testAppPath()));
        $items = iterator_to_array($runner->getDiscoveries()[HookDiscovery::class]->getItems(), false);

        expect(array_column($items, 'className'))->toBe([HookFixture::class, MenuFixture::class]);
    });

    it('scans again when the cache names a class that was deleted', function () {
        // A deleted class used to throw a ReflectionException while the cache was
        // applied, before `wp foehn discovery:clear` could run to empty it.
        $pool = new ArrayAdapter();
        $cache = new DiscoveryCache(DiscoveryCacheStrategy::FULL, $pool);

        seedDiscoveryCache($cache, $pool, 'Tests\\Fixtures\\DeletedHookFixture');

        $runner = new DiscoveryRunner(createTestContainer(), $cache, $pool, new DiscoveryLocations(testAppPath()));
        $runner->runEarlyDiscoveries();
        $runner->runMainDiscoveries();
        $runner->runLateDiscoveries();

        // The app directory is empty, so the scan finds nothing, and the cache it
        // writes no longer names the deleted class.
        expect($runner->getDiscoveries())->toBe([]);
        expect(wp_stub_get_calls('add_action'))->toBeEmpty();
        expect($pool->getItem(testDiscoveryLocation()->key)->get())->not->toHaveKey(HookDiscovery::class);
    });

    it('scans again when the cache was written for other code', function () {
        // A class that a deploy added is in no entry of the old cache, so only the
        // fingerprint can tell that the cache is stale.
        $pool = new ArrayAdapter();
        $cache = new DiscoveryCache(DiscoveryCacheStrategy::FULL, $pool);
        $fingerprint = new DiscoveryFingerprint(new DiscoveryLocations(testAppPath()));

        seedDiscoveryCache($cache, $pool, fingerprint: 'an-earlier-release');

        $runner = new DiscoveryRunner(createTestContainer(), $cache, $pool, new DiscoveryLocations(testAppPath()));
        $runner->runEarlyDiscoveries();

        expect($runner->getDiscoveries())->toBe([]);
        expect(wp_stub_get_calls('add_action'))->toBeEmpty();
        expect($fingerprint->stored($pool))->toBe($fingerprint->value());
    });

    it('scans again when the cache has no fingerprint', function () {
        $pool = new ArrayAdapter();
        $cache = new DiscoveryCache(DiscoveryCacheStrategy::FULL, $pool);

        seedDiscoveryCache($cache, $pool);
        $pool->deleteItem(DiscoveryFingerprint::KEY);

        $runner = new DiscoveryRunner(createTestContainer(), $cache, $pool, new DiscoveryLocations(testAppPath()));
        $runner->runEarlyDiscoveries();

        expect($runner->getDiscoveries())->toBe([]);
        expect($pool->hasItem(DiscoveryFingerprint::KEY))->toBeTrue();
    });

    it('warns in debug mode when it scans again for other code', function () {
        $pool = new ArrayAdapter();
        $cache = new DiscoveryCache(DiscoveryCacheStrategy::FULL, $pool);

        seedDiscoveryCache($cache, $pool, fingerprint: 'an-earlier-release');

        $runner = new DiscoveryRunner(
            createTestContainer(),
            $cache,
            $pool,
            new DiscoveryLocations(testAppPath()),
            new FoehnConfig(debug: true),
        );

        $warnings = [];
        set_error_handler(static function (int $errno, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        }, E_USER_WARNING);

        try {
            $runner->getDiscoveries();
        } finally {
            restore_error_handler();
        }

        expect($warnings)->toContain(
            '[Foehn] The discovery cache was written for other code: composer.lock, the release or the commit of the project changed. Discovery runs again.',
        );
    });

    it('stores the fingerprint before the first scan writes the cache', function () {
        $pool = new ArrayAdapter();
        $fingerprint = new DiscoveryFingerprint(new DiscoveryLocations(testAppPath()));

        new DiscoveryRunner(
            createTestContainer(),
            new DiscoveryCache(DiscoveryCacheStrategy::FULL, $pool),
            $pool,
            new DiscoveryLocations(testAppPath()),
        )->getDiscoveries();

        expect($fingerprint->stored($pool))->toBe($fingerprint->value());
    });

    it('ignores what the cache holds when caching is disabled', function () {
        $pool = new ArrayAdapter();

        seedDiscoveryCache(new DiscoveryCache(DiscoveryCacheStrategy::FULL, $pool), $pool);

        $runner = new DiscoveryRunner(
            createTestContainer(),
            new DiscoveryCache(DiscoveryCacheStrategy::NONE, $pool),
            $pool,
            new DiscoveryLocations(testAppPath()),
        );

        $runner->runEarlyDiscoveries();

        expect($runner->getDiscoveries())->toBe([]);
        expect(wp_stub_get_calls('add_action'))->toBeEmpty();
    });

    it('discovers opt-in hook classes from config', function () {
        $config = new FoehnConfig(hooks: [CleanHeadTags::class]);

        $runner = testDiscoveryRunner(createTestContainer(), testFixturePath('CustomDiscovery'), $config);

        $runner->runEarlyDiscoveries();

        // CleanHeadTags has #[AsAction] methods, and lives in the framework: it is
        // reached only because the config named it.
        expect($runner->getDiscoveries()[HookDiscovery::class]->getItems())->not->toHaveCount(0);
    });

    it('registers the methods of a configured hook instance', function () {
        $hook = new CleanHeadTags(tags: ['wp_generator']);

        $runner = testDiscoveryRunner(
            createTestContainer(),
            testFixturePath('CustomDiscovery'),
            new FoehnConfig(hooks: [$hook]),
        );
        $runner->runEarlyDiscoveries();

        $callbacks = array_column(array_column(wp_stub_get_calls('add_action'), 'args'), 'callback');

        expect($callbacks)->toHaveCount(1);
        expect($callbacks[0][0])->toBe($hook);
    });

    it('registers a configured hook instance from a warm cache', function () {
        // The cache keeps the class name only. The instance comes from the config of
        // this request, so a change to its options needs no discovery:clear.
        $pool = new ArrayAdapter();
        $cache = new DiscoveryCache(DiscoveryCacheStrategy::FULL, $pool);

        seedDiscoveryCache($cache, $pool, CleanHeadTags::class, 'cleanup');

        $hook = new CleanHeadTags(tags: ['wp_generator']);
        $runner = new DiscoveryRunner(
            createTestContainer(),
            $cache,
            $pool,
            new DiscoveryLocations(testAppPath()),
            new FoehnConfig(hooks: [$hook]),
        );
        $runner->runEarlyDiscoveries();

        $callbacks = array_column(array_column(wp_stub_get_calls('add_action'), 'args'), 'callback');

        expect($callbacks)->toHaveCount(1);
        expect($callbacks[0][0])->toBe($hook);
    });

    it('skips non-existent hook classes in config', function () {
        $runner = testDiscoveryRunner(
            createTestContainer(),
            testAppPath(),
            new FoehnConfig(hooks: ['NonExistent\\HookClass']),
        );

        $runner->runEarlyDiscoveries();

        expect($runner->hasRun(DiscoveryPhase::Early))->toBeTrue();
    });

    it('handles a missing config gracefully', function () {
        $runner = testDiscoveryRunner(createTestContainer(), testAppPath());

        $runner->runEarlyDiscoveries();

        expect($runner->hasRun(DiscoveryPhase::Early))->toBeTrue();
    });
});
