<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\MigrationDiscovery;
use Tempest\Reflection\ClassReflector;
use Tests\Fixtures\Migrations\BaseMigration;
use Tests\Fixtures\Migrations\LoggedMigration;
use Tests\Fixtures\Migrations\MoveShopOption;
use Tests\Fixtures\Migrations\NotAMigration;

beforeEach(function () {
    wp_stub_reset();
    $this->location = testDiscoveryLocation();
    $this->discovery = new MigrationDiscovery();
});

describe('MigrationDiscovery', function () {
    it('keeps the class name of a migration', function () {
        $this->discovery->discover($this->location, new ClassReflector(MoveShopOption::class));

        expect(iterator_to_array($this->discovery->getItems()))->toBe([['className' => MoveShopOption::class]]);
    });

    it('skips a class that does not implement MigratesUp', function () {
        $this->discovery->discover($this->location, new ClassReflector(NotAMigration::class));

        expect($this->discovery->getItems())->toHaveCount(0);
    });

    it('skips an abstract class and an interface', function () {
        $this->discovery->discover($this->location, new ClassReflector(BaseMigration::class));
        $this->discovery->discover($this->location, new ClassReflector(LoggedMigration::class));

        expect($this->discovery->getItems())->toHaveCount(0);
    });

    it('registers nothing and runs nothing on apply', function () {
        $this->discovery->discover($this->location, new ClassReflector(MoveShopOption::class));
        $this->discovery->apply();

        expect($GLOBALS['wp_stub_calls'])->toBe([]);
    });

    it('survives the discovery cache', function () {
        $source = new MigrationDiscovery();
        $location = discoverFixture($source, MoveShopOption::class);
        $restored = restoreThroughCacheFile($source, new MigrationDiscovery(), $location);

        expect(iterator_to_array($restored->getItems()))->toBe([['className' => MoveShopOption::class]]);
    });
});
