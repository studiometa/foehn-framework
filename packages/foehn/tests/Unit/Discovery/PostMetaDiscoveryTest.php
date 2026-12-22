<?php

declare(strict_types=1);

use Studiometa\Foehn\Attributes\AsPostMeta;
use Studiometa\Foehn\Discovery\DiscoveryProblems;
use Studiometa\Foehn\Discovery\PostMetaDiscovery;
use Tests\Fixtures\PostMeta\AbstractBase;
use Tests\Fixtures\PostMeta\Article;
use Tests\Fixtures\PostMeta\Book;
use Tests\Fixtures\PostMeta\ControlTypeMismatch;
use Tests\Fixtures\PostMeta\ControlWithoutPostType;
use Tests\Fixtures\PostMeta\Event;
use Tests\Fixtures\PostMeta\Gallery;
use Tests\Fixtures\PostMeta\Genre;
use Tests\Fixtures\PostMeta\InstanceSanitizer;
use Tests\Fixtures\PostMeta\InvalidObjectType;
use Tests\Fixtures\PostMeta\InvalidType;
use Tests\Fixtures\PostMeta\MissingSanitizer;
use Tests\Fixtures\PostMeta\Product;
use Tests\Fixtures\PostMeta\RepeatableControl;
use Tests\Fixtures\PostMeta\SchemalessArray;
use Tests\Fixtures\PostMeta\SelectWithoutOptions;
use Tests\Fixtures\PostMeta\TranslatedProduct;
use Tests\Fixtures\PostMeta\TranslatedUserMeta;
use Tests\Fixtures\PostMeta\UnknownControl;
use Studiometa\Foehn\Translations\TranslationMode;
use Tests\Fixtures\PostTypeFixture;

/**
 * @return list<array<string, mixed>>
 */
function discoveredMeta(string $fixture): array
{
    $discovery = new PostMetaDiscovery(new DiscoveryProblems());

    discoverFixture($discovery, $fixture);

    return array_values(iterator_to_array($discovery->getItems()));
}

describe('PostMetaDiscovery', function () {
    it('keeps the translation mode of a key on the item', function () {
        $items = discoveredMeta(TranslatedProduct::class);

        expect($items)->toHaveCount(2);
        expect($items[0]['attribute']->translation)->toBe(TranslationMode::Translate);
        expect($items[1]['attribute']->translation)->toBeNull();
    });

    it('reports a translation mode on meta that is not post or term meta', function () {
        $problems = rejectedProblems(
            fn(DiscoveryProblems $problems) => new PostMetaDiscovery($problems),
            TranslatedUserMeta::class,
        );

        expect($problems)->toHaveCount(1);
        expect($problems[0]['reason'])->toContain('has no translation');
        expect($problems[0]['fix'])->toContain('only post meta and term meta');
    });

    it('discovers one item per attribute', function () {
        expect(discoveredMeta(Product::class))->toHaveCount(3);
    });

    it('keeps the attribute instance on the item', function () {
        $items = discoveredMeta(Product::class);

        expect($items[0]['attribute'])->toBeInstanceOf(AsPostMeta::class);
        expect($items[0]['attribute']->key)->toBe('price');
        expect($items[0]['attribute']->type)->toBe('number');
        expect($items[0]['className'])->toBe(Product::class);
    });

    it('ignores a class with no meta declarations', function () {
        expect(discoveredMeta(PostTypeFixture::class))->toHaveCount(0);
    });

    it('infers the post type from the model that declares the key', function () {
        // Without a subtype, register_meta() registers the key for every post
        // type. A model declaring a key on itself never means that.
        foreach (discoveredMeta(Product::class) as $item) {
            expect($item['objectSubtype'])->toBe('product');
        }
    });

    it('infers the taxonomy for a term key', function () {
        expect(discoveredMeta(Genre::class)[0]['objectSubtype'])->toBe('genre');
    });

    it('falls back to the Timber model type', function () {
        // A model for a post type registered elsewhere still knows which one.
        expect(discoveredMeta(Article::class)[0]['objectSubtype'])->toBe('post');
    });

    it('takes an explicit subtype over the inferred one', function () {
        expect(discoveredMeta(Book::class)[0]['objectSubtype'])->toBe('page');
    });

    it('leaves a user key with no subtype', function () {
        // Users and comments have no subtypes in WordPress.
        expect(discoveredMeta(Book::class)[1]['objectSubtype'])->toBe('');
    });

    it('accepts an array with a schema, and one kept out of REST', function () {
        expect(discoveredMeta(Gallery::class))->toHaveCount(2);
    });

    it('ignores an abstract class carrying declarations its children inherit', function () {
        expect(discoveredMeta(AbstractBase::class))->toHaveCount(0);
    });

    it('reports a type register_meta does not accept', function () {
        $problems = rejectedProblems(
            fn(DiscoveryProblems $problems) => new PostMetaDiscovery($problems),
            InvalidType::class,
        );

        expect($problems)->toHaveCount(1);
        expect($problems[0]['attribute'])->toBe('#[AsPostMeta]');
        expect($problems[0]['reason'])->toContain("declares type 'float'");
        expect($problems[0]['fix'])->toBe('Set type to one of string, boolean, integer, number, array, object.');
    });

    it('reports an object type register_meta does not accept', function () {
        $problems = rejectedProblems(
            fn(DiscoveryProblems $problems) => new PostMetaDiscovery($problems),
            InvalidObjectType::class,
        );

        expect($problems)->toHaveCount(1);
        expect($problems[0]['attribute'])->toBe('#[AsPostMeta]');
        expect($problems[0]['reason'])->toContain("declares objectType 'widget'");
        expect($problems[0]['fix'])->toBe('Set objectType to one of post, term, user, comment.');
    });

    it('reports an array shown in REST with no schema', function () {
        // WordPress refuses to build a REST schema for an array whose items it
        // cannot describe, and says so only under WP_DEBUG.
        $problems = rejectedProblems(
            fn(DiscoveryProblems $problems) => new PostMetaDiscovery($problems),
            SchemalessArray::class,
        );

        expect($problems)->toHaveCount(1);
        expect($problems[0]['attribute'])->toBe('#[AsPostMeta]');
        expect($problems[0]['reason'])->toContain('needs a schema');
        expect($problems[0]['fix'])->toBe('Add a `schema` to #[AsPostMeta], or set showInRest: false.');
    });

    it('reports a sanitizer that does not exist', function () {
        $problems = rejectedProblems(
            fn(DiscoveryProblems $problems) => new PostMetaDiscovery($problems),
            MissingSanitizer::class,
        );

        expect($problems)->toHaveCount(1);
        expect($problems[0]['attribute'])->toBe('#[AsPostMeta]');
        expect($problems[0]['reason'])->toContain('that does not exist');
        expect($problems[0]['fix'])
            ->toBe(
                'Add `public static function sanitizeNothing(mixed $value): mixed` to '
                . MissingSanitizer::class
                . ', or remove `sanitize`.',
            );
    });

    it('reports a sanitizer that is not static', function () {
        // Timber\\Post declares a protected constructor, so there is nothing to
        // call an instance method on when apply() runs.
        $problems = rejectedProblems(
            fn(DiscoveryProblems $problems) => new PostMetaDiscovery($problems),
            InstanceSanitizer::class,
        );

        expect($problems)->toHaveCount(1);
        expect($problems[0]['attribute'])->toBe('#[AsPostMeta]');
        expect($problems[0]['reason'])->toContain('must be public static');
        expect($problems[0]['fix'])
            ->toBe('Declare ' . InstanceSanitizer::class . '::sanitizeSku() as `public static`.');
    });
    it('accepts a control for each type it edits', function () {
        expect(discoveredMeta(Event::class))->toHaveCount(7);
    });

    it('reports a problem with a control, and skips the key', function (string $fixture, string $reason, string $fix) {
        $problems = rejectedProblems(fn(DiscoveryProblems $problems) => new PostMetaDiscovery($problems), $fixture);

        expect($problems)->toHaveCount(1);
        expect($problems[0]['reason'])->toContain($reason);
        expect($problems[0]['fix'])->toBe($fix);
    })->with([
        'unknown control' => [
            UnknownControl::class,
            "declares control 'date', which the meta box cannot draw",
            'Set control to one of text, textarea, email, url, tel, number, select, checkbox.',
        ],
        'control for another type' => [
            ControlTypeMismatch::class,
            "is type 'string', which a checkbox control cannot edit",
            'Set type to boolean, or choose another control.',
        ],
        'select with no options' => [
            SelectWithoutOptions::class,
            'is a select with no options',
            'Add `options` as value => label.',
        ],
        'repeatable key' => [
            RepeatableControl::class,
            'the key is not single post meta',
            "Remove `control`, or declare the key with single: true and objectType: 'post'.",
        ],
        'no post type' => [
            ControlWithoutPostType::class,
            'no post type to show the meta box on',
            'Declare the key on a class with #[AsPostType] or #[AsTimberModel], or set objectSubtype.',
        ],
    ]);
});
