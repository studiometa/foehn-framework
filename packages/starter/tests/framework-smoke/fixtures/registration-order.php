<?php

declare(strict_types=1);

/**
 * The registration order of post types, taxonomies and menu locations.
 *
 * The classes are discovered in the reverse order of their names, as a scan in
 * filesystem order can do. WordPress must still get them by `order`, then by class
 * name: the order of the post types and taxonomies in its globals is the order of
 * the admin menu, and the order of the menu locations is the order of the
 * "Menu Locations" screen.
 *
 * Run by `RegistrationOrderTest` through `wp eval-file`. One line of JSON, because
 * `Site::wp()` hands back the last line of a command.
 */

use Studiometa\Foehn\Attributes\AsMenu;
use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Attributes\AsTaxonomy;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Studiometa\Foehn\Discovery\MenuDiscovery;
use Studiometa\Foehn\Discovery\PostTypeDiscovery;
use Studiometa\Foehn\Discovery\TaxonomyDiscovery;
use Studiometa\Foehn\Models\Post;
use Tempest\Discovery\DiscoveryLocation;
use Tempest\Reflection\ClassReflector;
use Timber\Term;

#[AsPostType(name: 'smoke_order_zebra')]
#[AsMenu(location: 'smoke_order_zebra', description: 'Zebra')]
final class SmokeOrderZebra extends Post {}

#[AsPostType(name: 'smoke_order_alpha')]
#[AsMenu(location: 'smoke_order_alpha', description: 'Alpha')]
final class SmokeOrderAlpha extends Post {}

#[AsPostType(name: 'smoke_order_first', order: -10)]
#[AsMenu(location: 'smoke_order_first', description: 'First', order: -10)]
final class SmokeOrderYak extends Post {}

#[AsTaxonomy(name: 'smoke_order_zebra')]
final class SmokeOrderZebraTerm extends Term {}

#[AsTaxonomy(name: 'smoke_order_alpha')]
final class SmokeOrderAlphaTerm extends Term {}

#[AsTaxonomy(name: 'smoke_order_first', order: -10)]
final class SmokeOrderYakTerm extends Term {}

$location = new DiscoveryLocation('Smoke\\', __DIR__);

$postTypes = new PostTypeDiscovery(new DiscoveryProblems());
$taxonomies = new TaxonomyDiscovery(new DiscoveryProblems());
$menus = new MenuDiscovery();

foreach ([SmokeOrderZebra::class, SmokeOrderYak::class, SmokeOrderAlpha::class] as $class) {
    $postTypes->discover($location, new ClassReflector($class));
    $menus->discover($location, new ClassReflector($class));
}

foreach ([SmokeOrderZebraTerm::class, SmokeOrderYakTerm::class, SmokeOrderAlphaTerm::class] as $class) {
    $taxonomies->discover($location, new ClassReflector($class));
}

$postTypes->apply();
$taxonomies->apply();
$menus->apply();

$only = static fn(array $names): array => array_values(array_filter(
    $names,
    static fn(string $name): bool => str_starts_with($name, 'smoke_order_'),
));

echo wp_json_encode([
    'postTypes' => $only(array_keys(get_post_types())),
    'taxonomies' => $only(array_keys(get_taxonomies())),
    'menus' => $only(array_keys(get_registered_nav_menus())),
]);
