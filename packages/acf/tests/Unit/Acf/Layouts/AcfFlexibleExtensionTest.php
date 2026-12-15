<?php

declare(strict_types=1);

use Studiometa\Foehn\Acf\Layouts\AcfFlexibleExtension;
use Studiometa\Foehn\Acf\Layouts\AcfFlexibleRenderer;
use Studiometa\Foehn\Acf\Layouts\AcfLayoutRegistry;
use Studiometa\Foehn\Attributes\AsAcfLayout;
use Studiometa\Foehn\Attributes\AsTwigExtension;
use Studiometa\Foehn\Blocks\AcfBlockRenderer;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Tests\Fixtures\AcfLayoutFixture;
use Timber\Post;
use Timber\Term;
use Timber\User;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The extension, with the quote layout, rendering each row as `<template>:<text>`.
 */
function flexibleExtension(): AcfFlexibleExtension
{
    $view = new class implements ViewEngineInterface {
        public function render(string $template, array|object $context = []): string
        {
            return sprintf('<p>%s:%s</p>', $template, ((array) $context)['text'] ?? '');
        }

        public function renderFirst(array $templates, array|object $context = []): string
        {
            return $this->render($templates[0] ?? '', $context);
        }

        public function exists(string $template): bool
        {
            return true;
        }

        public function share(string $key, mixed $value): void {}

        public function getShared(): array
        {
            return [];
        }
    };

    $registry = new AcfLayoutRegistry();
    $registry->register(new AsAcfLayout(name: 'quote', title: 'Quote'), AcfLayoutFixture::class);

    return new AcfFlexibleExtension(new AcfFlexibleRenderer($registry, $view, new AcfBlockRenderer()));
}

/**
 * A Timber object of the class, with this ID and no WordPress behind it.
 *
 * @template T of Post|Term|User
 * @param class-string<T> $className
 * @return T
 */
function timberObject(string $className, int $id): Post|Term|User
{
    $object = new ReflectionClass($className)->newInstanceWithoutConstructor();
    $object->ID = $id;

    return $object;
}

beforeEach(function () {
    wp_stub_reset();
    bootTestContainer();
});

afterEach(function () {
    tearDownTestContainer();
});

describe('AcfFlexibleExtension', function () {
    it('is a discovered Twig extension with a flexible() function', function () {
        $extension = flexibleExtension();

        expect(new ReflectionClass(AcfFlexibleExtension::class)->getAttributes(AsTwigExtension::class))->toHaveCount(1);
        expect(array_map(fn($function) => $function->getName(), $extension->getFunctions()))->toBe(['flexible']);
    });

    it('renders rows in a template, as HTML', function () {
        $twig = new Environment(new ArrayLoader(['page' => '{{ flexible(sections) }}']));
        $twig->addExtension(flexibleExtension());

        $html = $twig->render('page', ['sections' => [['acf_fc_layout' => 'quote', 'text' => '<em>hi</em>']]]);

        expect($html)->toBe('<p>flexible/quote:<EM>HI</EM></p>');
    });

    it('renders nothing for a value that is not rows', function (mixed $value) {
        expect(flexibleExtension()->flexible($value))->toBe('');
    })->with([
        'null' => null,
        'false' => false,
        'a string' => 'quote',
    ]);

    it('reads the field of a Timber object, or of an ID', function (mixed $source, int|string $objectId) {
        $GLOBALS['wp_stub_acf_fields'][$objectId]['sections'] = [['acf_fc_layout' => 'quote', 'text' => 'x']];

        expect(flexibleExtension()->flexible($source, 'sections'))->toBe('<p>flexible/quote:X</p>');
        expect(wp_stub_get_calls('get_field')[0]['args']['postId'])->toBe($objectId);
    })->with([
        'a post' => [timberObject(Post::class, 12), 12],
        'a term' => [timberObject(Term::class, 7), 'term_7'],
        'a user' => [timberObject(User::class, 3), 'user_3'],
        'a post ID' => [12, 12],
        'the options page' => ['option', 'option'],
    ]);

    it('refuses a field name with a source ACF cannot read', function () {
        flexibleExtension()->flexible([], 'sections');
    })->throws(InvalidArgumentException::class, 'not array');
});
