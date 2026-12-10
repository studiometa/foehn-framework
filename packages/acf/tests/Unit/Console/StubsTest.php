<?php

declare(strict_types=1);

namespace Tests\Unit\Console;

use ReflectionClass;
use Studiometa\Foehn\Attributes\AsAcfBlock;
use Studiometa\Foehn\Attributes\AsAcfFieldGroup;
use Studiometa\Foehn\Attributes\AsAcfOptionsPage;
use Studiometa\Foehn\Console\Stubs\AcfBlockStub;
use Studiometa\Foehn\Console\Stubs\FieldGroupStub;
use Studiometa\Foehn\Console\Stubs\OptionsPageStub;
use Studiometa\Foehn\Contracts\AcfBlockInterface;
use Studiometa\Foehn\Contracts\ViewEngineInterface;
use Tempest\Discovery\SkipDiscovery;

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

/**
 * The stubs the make: commands copy from.
 *
 * Each carries real attributes, so #[SkipDiscovery] on it is load-bearing:
 * without it, scanning this package registers a dummy ACF block on every site.
 */
describe('ACF stubs', function (): void {
    it('AcfBlockStub has correct attributes and implements AcfBlockInterface', function (): void {
        $reflection = new ReflectionClass(AcfBlockStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsAcfBlock::class))
            ->toHaveCount(1)
            ->and($reflection->implementsInterface(AcfBlockInterface::class))
            ->toBeTrue();
    });

    it('FieldGroupStub has correct attributes', function (): void {
        $reflection = new ReflectionClass(FieldGroupStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsAcfFieldGroup::class))
            ->toHaveCount(1);

        $attribute = $reflection->getAttributes(AsAcfFieldGroup::class)[0]->newInstance();
        expect($attribute->name)->toBe('dummy_field_group');
        expect($attribute->title)->toBe('Dummy Field Group');
    });

    it('OptionsPageStub has correct attributes', function (): void {
        $reflection = new ReflectionClass(OptionsPageStub::class);

        expect($reflection->getAttributes(SkipDiscovery::class))
            ->toHaveCount(1)
            ->and($reflection->getAttributes(AsAcfOptionsPage::class))
            ->toHaveCount(1);

        $attribute = $reflection->getAttributes(AsAcfOptionsPage::class)[0]->newInstance();
        expect($attribute->menuSlug)->toBe('dummy-options');
    });

    it('AcfBlockStub renders blocks/<name> with the context it gets', function (): void {
        $html = new AcfBlockStub(stubRecordingView())->render(['title' => 'Hello']);

        expect($html)->toBe('blocks/dummy-acf-block ' . json_encode(['title' => 'Hello']));
    });
});
