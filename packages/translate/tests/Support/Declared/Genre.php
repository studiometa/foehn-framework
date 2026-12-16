<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Tests\Support\Declared;

use Studiometa\Foehn\Attributes\AsPostMeta;
use Studiometa\Foehn\Attributes\AsTaxonomy;
use Studiometa\Foehn\Translations\TranslationMode;
use Timber\Term;

#[AsTaxonomy(name: 'genre', singular: 'Genre', plural: 'Genres')]
#[AsPostMeta(key: 'colour', objectType: 'term', translation: TranslationMode::Copy)]
#[AsPostMeta(key: 'blurb', objectType: 'term', translation: TranslationMode::TranslateOnce)]
#[AsPostMeta(key: 'strapline', objectType: 'term', translation: TranslationMode::Translate)]
final class Genre extends Term {}
