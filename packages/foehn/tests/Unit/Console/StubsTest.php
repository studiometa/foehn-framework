<?php

declare(strict_types=1);

namespace Tests\Unit\Console;

use ReflectionClass;
use Studiometa\Foehn\Attributes\AsAbility;
use Studiometa\Foehn\Attributes\AsAction;
use Studiometa\Foehn\Attributes\AsBlock;
use Studiometa\Foehn\Attributes\AsBlockPattern;
use Studiometa\Foehn\Attributes\AsContextProvider;
use Studiometa\Foehn\Attributes\AsFilter;
use Studiometa\Foehn\Attributes\AsImageSize;
use Studiometa\Foehn\Attributes\AsMenu;
use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Attributes\AsSeeder;
use Studiometa\Foehn\Attributes\AsShortcode;
use Studiometa\Foehn\Attributes\AsTaxonomy;
use Studiometa\Foehn\Attributes\AsTemplateController;
use Studiometa\Foehn\Console\Stubs\AbilityInputStub;
use Studiometa\Foehn\Console\Stubs\AbilityStub;
use Studiometa\Foehn\Console\Stubs\BlockPatternStub;
use Studiometa\Foehn\Console\Stubs\BlockStub;
use Studiometa\Foehn\Console\Stubs\ContextProviderStub;
use Studiometa\Foehn\Console\Stubs\HooksStub;
use Studiometa\Foehn\Console\Stubs\ImageSizeStub;
use Studiometa\Foehn\Console\Stubs\InteractiveBlockStub;
use Studiometa\Foehn\Console\Stubs\MenuStub;
use Studiometa\Foehn\Console\Stubs\MigrationStub;
use Studiometa\Foehn\Console\Stubs\ModelStub;
use Studiometa\Foehn\Console\Stubs\PostTypeStub;
use Studiometa\Foehn\Console\Stubs\SeederStub;
use Studiometa\Foehn\Console\Stubs\ShortcodeStub;
use Studiometa\Foehn\Console\Stubs\TaxonomyStub;
use Studiometa\Foehn\Console\Stubs\TemplateControllerStub;
use Studiometa\Foehn\Contracts\BlockInterface;
use Studiometa\Foehn\Contracts\BlockPatternInterface;
use Studiometa\Foehn\Contracts\ContextProviderInterface;
use Studiometa\Foehn\Contracts\InteractiveBlockInterface;
use Studiometa\Foehn\Contracts\MigratesUp;
use Studiometa\Foehn\Contracts\SeederInterface;
use Studiometa\Foehn\Contracts\TemplateControllerInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Tempest\Discovery\SkipDiscovery;
use WP_Block;
use WP_Post;

/**
 * A view engine that returns the template name and the context it got, so a test
 * can check what a stub renders.
 */
function stubRecordingView(): ViewEngineInterface
{
    return new class implements ViewEngineInterface {
        public function render(string $template, array|object $context = []): string
        {
            return $template . ' ' . json_encode($context);
        }

        public function renderFirst(array $templates, array|object $context = []): string
        {
            return $this->render($templates[0], $context);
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
}

describe('Stubs', function (): void {
    it('PostTypeStub has correct attributes', function (): void {
        $reflection = new ReflectionClass(PostTypeStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsPostType::class))
            ->toHaveCount(1);

        $attribute = $reflection->getAttributes(AsPostType::class)[0]->newInstance();
        expect($attribute->name)->toBe('dummy-post-type');
    });

    it('TaxonomyStub has correct attributes', function (): void {
        $reflection = new ReflectionClass(TaxonomyStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsTaxonomy::class))
            ->toHaveCount(1);

        $attribute = $reflection->getAttributes(AsTaxonomy::class)[0]->newInstance();
        expect($attribute->name)->toBe('dummy-taxonomy');
    });

    it('BlockStub has correct attributes and implements BlockInterface', function (): void {
        $reflection = new ReflectionClass(BlockStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsBlock::class))
            ->toHaveCount(1)
            ->and($reflection->implementsInterface(BlockInterface::class))
            ->toBeTrue();

        $attribute = $reflection->getAttributes(AsBlock::class)[0]->newInstance();
        expect($attribute->name)->toBe('theme/dummy-block');
    });

    it('InteractiveBlockStub implements InteractiveBlockInterface', function (): void {
        $reflection = new ReflectionClass(InteractiveBlockStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsBlock::class))
            ->toHaveCount(1)
            ->and($reflection->implementsInterface(InteractiveBlockInterface::class))
            ->toBeTrue();

        $attribute = $reflection->getAttributes(AsBlock::class)[0]->newInstance();
        expect($attribute->interactivity)->toBeTrue();
    });

    it('BlockPatternStub has correct attributes and implements BlockPatternInterface', function (): void {
        $reflection = new ReflectionClass(BlockPatternStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsBlockPattern::class))
            ->toHaveCount(1)
            ->and($reflection->implementsInterface(BlockPatternInterface::class))
            ->toBeTrue();
    });

    it('ContextProviderStub has correct attributes and implements ContextProviderInterface', function (): void {
        $reflection = new ReflectionClass(ContextProviderStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsContextProvider::class))
            ->toHaveCount(1)
            ->and($reflection->implementsInterface(ContextProviderInterface::class))
            ->toBeTrue();
    });

    it('ShortcodeStub has correct attributes', function (): void {
        $reflection = new ReflectionClass(ShortcodeStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))->toHaveCount(1);

        // Check method has AsShortcode attribute
        $method = $reflection->getMethod('handle');
        expect($method->getAttributes(AsShortcode::class))->toHaveCount(1);
    });

    it('TemplateControllerStub has correct attributes and implements TemplateControllerInterface', function (): void {
        $reflection = new ReflectionClass(TemplateControllerStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsTemplateController::class))
            ->toHaveCount(1)
            ->and($reflection->implementsInterface(TemplateControllerInterface::class))
            ->toBeTrue();

        $attribute = $reflection->getAttributes(AsTemplateController::class)[0]->newInstance();
        expect($attribute->templates)->toBe('dummy-template');
    });

    it('HooksStub has correct attributes and hook methods', function (): void {
        $reflection = new ReflectionClass(HooksStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))->toHaveCount(1);

        // Check methods have hook attributes
        $initMethod = $reflection->getMethod('onInit');
        expect($initMethod->getAttributes(AsAction::class))->toHaveCount(1);

        $filterMethod = $reflection->getMethod('filterTitle');
        expect($filterMethod->getAttributes(AsFilter::class))->toHaveCount(1);
    });

    it('ModelStub has correct attributes and extends Timber Post', function (): void {
        $reflection = new ReflectionClass(ModelStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))->toHaveCount(1);
        expect($reflection->getParentClass()->getName())->toBe('Timber\\Post');
    });

    it('MenuStub has correct attributes', function (): void {
        $reflection = new ReflectionClass(MenuStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsMenu::class))
            ->toHaveCount(1);

        $attribute = $reflection->getAttributes(AsMenu::class)[0]->newInstance();
        expect($attribute->location)->toBe('dummy-menu');
    });

    it('ImageSizeStub has correct attributes', function (): void {
        $reflection = new ReflectionClass(ImageSizeStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsImageSize::class))
            ->toHaveCount(1);

        $attribute = $reflection->getAttributes(AsImageSize::class)[0]->newInstance();
        expect($attribute->name)->toBe('dummy-size');
        expect($attribute->width)->toBe(800);
        expect($attribute->height)->toBe(600);
        expect($attribute->crop)->toBeTrue();
    });

    it('AbilityStub has correct attributes and takes the input stub', function (): void {
        $reflection = new ReflectionClass(AbilityStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsAbility::class))
            ->toHaveCount(1)
            ->and(new ReflectionClass(AbilityInputStub::class)->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1);

        $attribute = $reflection->getAttributes(AsAbility::class)[0]->newInstance();
        expect($attribute->name)->toBe('theme/dummy-ability');
        expect((string) $reflection->getMethod('__invoke')->getParameters()[0]->getType())
            ->toBe(AbilityInputStub::class);
    });

    it('AbilityStub returns the titles of the published posts that match the input', function (): void {
        wp_stub_reset();

        $post = new WP_Post();
        $post->ID = 7;
        $post->post_title = 'Hello';
        $stored = new WP_Post();
        $stored->post_title = 'World';
        $GLOBALS['wp_stub_posts'][8] = $stored;
        $GLOBALS['wp_stub_get_posts'] = [$post, 8];

        $titles = new AbilityStub()(new AbilityInputStub('hello', 2));

        expect($titles)->toBe(['Hello', 'World']);
        expect(wp_stub_get_calls('get_posts')[0]['args']['args'])->toBe([
            's' => 'hello',
            'posts_per_page' => 2,
            'post_status' => 'publish',
        ]);

        wp_stub_reset();
    });

    it('SeederStub has correct attributes and implements SeederInterface', function (): void {
        $reflection = new ReflectionClass(SeederStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsSeeder::class))
            ->toHaveCount(1)
            ->and($reflection->implementsInterface(SeederInterface::class))
            ->toBeTrue();

        $attribute = $reflection->getAttributes(AsSeeder::class)[0]->newInstance();
        expect($attribute->order)->toBe(10);
        expect($attribute->description)->toBe('Dummy content');
    });

    it('MigrationStub skips discovery and implements MigratesUp', function (): void {
        $reflection = new ReflectionClass(MigrationStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->implementsInterface(MigratesUp::class))
            ->toBeTrue()
            ->and(new MigrationStub()->name)
            ->toBe('0000-00-00_dummy_migration');
    });

    it('BlockStub renders blocks/<name> with the data of compose()', function (): void {
        $html = new BlockStub(stubRecordingView())->render(['title' => 'Hello'], '<p>Inner</p>', new WP_Block());

        expect($html)->toBe(
            'blocks/dummy-block '
                . json_encode([
                    'attributes' => ['title' => 'Hello'],
                    'content' => '<p>Inner</p>',
                    'title' => 'Hello',
                ]),
        );
    });

    it('InteractiveBlockStub renders blocks/<name> with the data of compose()', function (): void {
        $html = new InteractiveBlockStub(stubRecordingView())->render(['count' => 3], '', new WP_Block());

        expect($html)->toBe(
            'blocks/dummy-block '
                . json_encode([
                    'attributes' => ['count' => 3],
                    'content' => '',
                    'initial_count' => 3,
                ]),
        );
    });
});
