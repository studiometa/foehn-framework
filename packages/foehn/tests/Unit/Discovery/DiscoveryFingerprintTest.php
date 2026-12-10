<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\DiscoveryFingerprint;
use Studiometa\Foehn\Discovery\DiscoveryLocations;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * A Composer project in a temporary directory, with an empty app directory.
 *
 * @return array{root: string, fingerprint: Closure(): DiscoveryFingerprint}
 */
function fingerprintProject(string $lock = '{"packages": []}', ?string $reference = 'abc1234'): array
{
    $root = sys_get_temp_dir() . '/foehn-tests/fingerprint-' . bin2hex(random_bytes(4));

    mkdir($root . '/vendor/composer', 0o777, true);
    mkdir($root . '/app', 0o777, true);
    file_put_contents($root . '/composer.json', '{}');
    file_put_contents($root . '/composer.lock', $lock);
    file_put_contents($root . '/vendor/composer/installed.json', '{"packages": []}');
    file_put_contents(
        $root . '/vendor/composer/installed.php',
        '<?php return '
        . var_export([
            'root' => ['pretty_version' => 'dev-main', 'reference' => $reference],
            'versions' => [],
        ], true)
        . ';',
    );

    return [
        'root' => $root,
        'fingerprint' => static fn(): DiscoveryFingerprint => new DiscoveryFingerprint(new DiscoveryLocations($root
        . '/app')),
    ];
}

describe('DiscoveryFingerprint', function () {
    beforeEach(fn() => putenv('OTEL_RESOURCE_ATTRIBUTES'));
    afterEach(fn() => putenv('OTEL_RESOURCE_ATTRIBUTES'));

    it('reads composer.lock, the release and the version of the project', function () {
        ['root' => $root, 'fingerprint' => $fingerprint] = fingerprintProject();
        putenv('OTEL_RESOURCE_ATTRIBUTES=service.version=1.4.0,service.name=site');

        expect($fingerprint()->parts())->toBe([
            'composerLock' => hash_file('xxh128', $root . '/composer.lock'),
            'release' => '1.4.0',
            'project' => 'dev-main@abc1234',
        ]);
    });

    it('gives null values outside a Composer project', function () {
        expect(new DiscoveryFingerprint(new DiscoveryLocations(testAppPath()))->parts())->toBe([
            'composerLock' => null,
            'release' => null,
            'project' => null,
        ]);
    });

    it('gives no project version when installed.php cannot give one', function (string $installed) {
        ['root' => $root, 'fingerprint' => $fingerprint] = fingerprintProject();
        file_put_contents($root . '/vendor/composer/installed.php', $installed);

        expect($fingerprint()->parts()['project'])->toBeNull();
    })->with([
        'a file that throws' => ['<?php throw new RuntimeException("broken");'],
        'no root package' => ["<?php return ['versions' => []];"],
        'no version and no commit' => ["<?php return ['root' => ['pretty_version' => '', 'reference' => null]];"],
    ]);

    it('changes when composer.lock, the release or the commit changes', function () {
        $first = fingerprintProject()['fingerprint']()->value();

        expect(fingerprintProject()['fingerprint']()->value())->toBe($first);
        expect(fingerprintProject(lock: '{"packages": [1]}')['fingerprint']()->value())->not->toBe($first);
        expect(fingerprintProject(reference: 'def5678')['fingerprint']()->value())->not->toBe($first);

        putenv('OTEL_RESOURCE_ATTRIBUTES=service.version=1.5.0');

        expect(fingerprintProject()['fingerprint']()->value())->not->toBe($first);
    });

    it('finds an outdated cache only when the pool holds an entry', function () {
        $fingerprint = new DiscoveryFingerprint(new DiscoveryLocations(testAppPath()));
        $location = testDiscoveryLocation();
        $pool = new ArrayAdapter();

        // An empty pool, with or without another fingerprint: there is nothing to clear.
        expect($fingerprint->isOutdated($pool, [$location]))->toBeFalse();
        $pool->save($pool->getItem(DiscoveryFingerprint::KEY)->set('other'));
        expect($fingerprint->isOutdated($pool, [$location]))->toBeFalse();

        $pool->save($pool->getItem($location->key)->set([]));
        expect($fingerprint->isOutdated($pool, [$location]))->toBeTrue();

        $pool->deleteItem(DiscoveryFingerprint::KEY);
        expect($fingerprint->isOutdated($pool, [$location]))->toBeTrue();

        $fingerprint->save($pool);
        expect($fingerprint->stored($pool))->toBe($fingerprint->value());
        expect($fingerprint->isOutdated($pool, [$location]))->toBeFalse();
    });
});
