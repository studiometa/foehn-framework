<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\DiscoveryItemOrder;
use Tempest\Discovery\DiscoveryItems;

describe('DiscoveryItemOrder', function () {
    it('sorts the items of a location by class name', function () {
        $location = testDiscoveryLocation();
        $items = new DiscoveryItems()->addForLocation($location, [
            ['className' => 'App\\Zebra'],
            ['className' => 'App\\Alpha'],
            ['className' => 'App\\Middle'],
        ]);

        $sorted = DiscoveryItemOrder::byClassName($items);

        expect(array_column($sorted->getForLocation($location), 'className'))->toBe([
            'App\\Alpha',
            'App\\Middle',
            'App\\Zebra',
        ]);
    });

    it('keeps the order of the locations', function () {
        $package = testDiscoveryLocation('Package\\', __DIR__);
        $app = testDiscoveryLocation();
        $items = new DiscoveryItems()
            ->addForLocation($package, [['className' => 'Package\\Zebra'], ['className' => 'Package\\Alpha']])
            ->addForLocation($app, [['className' => 'App\\Zebra'], ['className' => 'App\\Alpha']]);

        $classes = array_column(iterator_to_array(DiscoveryItemOrder::byClassName($items), false), 'className');

        expect($classes)->toBe(['Package\\Alpha', 'Package\\Zebra', 'App\\Alpha', 'App\\Zebra']);
    });

    it('keeps the declaration order of the items of one class', function () {
        $location = testDiscoveryLocation();
        $items = new DiscoveryItems()->addForLocation($location, [
            ['className' => 'App\\Hooks', 'methodName' => 'second'],
            ['className' => 'App\\Alpha', 'methodName' => 'only'],
            ['className' => 'App\\Hooks', 'methodName' => 'first'],
        ]);

        $sorted = DiscoveryItemOrder::byClassName($items)->getForLocation($location);

        expect(array_column($sorted, 'methodName'))->toBe(['only', 'second', 'first']);
    });

    it('keeps a location entry that is not a list as it is', function () {
        $items = new DiscoveryItems(['/app' => 'not-a-list']);

        expect(DiscoveryItemOrder::byClassName($items)->__serialize())->toBe(['/app' => 'not-a-list']);
    });

    it('reads the class from the keys that discoveries use', function (mixed $item, string $class) {
        expect(DiscoveryItemOrder::classOf($item))->toBe($class);
    })->with([
        'className' => [['className' => 'App\\A'], 'App\\A'],
        'class' => [['class' => 'App\\B'], 'App\\B'],
        'handlerClass' => [['handlerClass' => 'App\\C'], 'App\\C'],
        'a class name' => ['App\\D', 'App\\D'],
        'no class' => [['name' => 'x'], ''],
        'not an array' => [42, ''],
    ]);
});
