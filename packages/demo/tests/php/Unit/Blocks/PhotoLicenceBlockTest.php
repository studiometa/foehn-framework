<?php

declare(strict_types=1);

use Demo\Blocks\PhotoLicenceBlock;
use Studiometa\Foehn\Attributes\AsBlock;

describe('PhotoLicenceBlock', function () {
    it('hooks itself after each contact sheet', function () {
        $attribute = new ReflectionClass(PhotoLicenceBlock::class)->getAttributes(AsBlock::class)[0]->newInstance();

        expect($attribute->blockHooks)->toBe(['theme/contact-sheet' => 'after']);
    });

    it('has a default text, because WordPress inserts it with its default attributes', function () {
        expect(PhotoLicenceBlock::attributes()['text']['default'])->not->toBe('');
    });

    it('gives the text to the template', function () {
        $context = new PhotoLicenceBlock(createFakeViewEngine())->compose(
            ['text' => 'Ask first.'],
            '',
            new WP_Block([]),
        );

        expect($context)->toBe(['text' => 'Ask first.']);
    });
});
