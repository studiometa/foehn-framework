<?php

declare(strict_types=1);

namespace Tests\Fixtures\PostMeta;

use Studiometa\Foehn\Attributes\AsPostMeta;
use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Translations\TranslationMode;
use Timber\Post;

#[AsPostType(name: 'gadget', singular: 'Gadget', plural: 'Gadgets')]
#[AsPostMeta(key: 'tagline', translation: TranslationMode::Translate)]
#[AsPostMeta(key: 'serial')]
final class TranslatedProduct extends Post {}
