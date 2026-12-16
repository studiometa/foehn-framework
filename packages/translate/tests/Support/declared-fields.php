<?php

declare(strict_types=1);

use Studiometa\Foehn\Discovery\AcfFieldGroupDiscovery;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Studiometa\Foehn\Discovery\PostMetaDiscovery;
use Studiometa\Foehn\Translate\Tests\Support\Declared\Genre;
use Studiometa\Foehn\Translate\Tests\Support\Declared\OptionsFields;
use Studiometa\Foehn\Translate\Tests\Support\Declared\PageFields;
use Studiometa\Foehn\Translate\Tests\Support\Declared\PressFields;
use Studiometa\Foehn\Translate\Tests\Support\Declared\Project;
use Studiometa\Foehn\Translate\Tests\Support\Declared\TermFields;
use Studiometa\Foehn\Translate\Wpml\DeclaredFields;
use Tempest\Reflection\ClassReflector;

/**
 * The declared fields of the test fixtures, read from discovery as in production.
 *
 * @param list<class-string> $models The classes with #[AsPostMeta].
 * @param list<class-string> $groups The classes with #[AsAcfFieldGroup].
 */
function declaredFields(array $models = [Project::class, Genre::class], array $groups = [PressFields::class, TermFields::class, OptionsFields::class, PageFields::class]): DeclaredFields
{
    $location = testDiscoveryLocation('Studiometa\\Foehn\\Translate\\Tests\\', __DIR__);
    $meta = new PostMetaDiscovery(new DiscoveryProblems());
    $acf = new AcfFieldGroupDiscovery(new DiscoveryProblems());

    foreach ($models as $model) {
        $meta->discover($location, new ClassReflector($model));
    }

    foreach ($groups as $group) {
        $acf->discover($location, new ClassReflector($group));
    }

    return new DeclaredFields(translateDiscoveryRunner([
        PostMetaDiscovery::class => $meta,
        AcfFieldGroupDiscovery::class => $acf,
    ]));
}
