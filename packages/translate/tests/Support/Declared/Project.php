<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate\Tests\Support\Declared;

use Studiometa\Foehn\Attributes\AsPostMeta;
use Studiometa\Foehn\Attributes\AsPostType;
use Studiometa\Foehn\Translations\TranslationMode;
use Timber\Post;

/**
 * A model with declared, undeclared and ignored meta.
 */
#[AsPostType(name: 'project', singular: 'Project', plural: 'Projects')]
#[AsPostMeta(key: 'client', translation: TranslationMode::Translate)]
#[AsPostMeta(key: 'year', type: 'integer', control: 'number', translation: TranslationMode::Copy)]
#[AsPostMeta(key: 'notes', translation: TranslationMode::TranslateOnce)]
#[AsPostMeta(key: 'internal', translation: TranslationMode::Ignore)]
#[AsPostMeta(key: 'subtitle', control: 'text')]
#[AsPostMeta(key: 'rating', type: 'integer')]
#[AsPostMeta(key: 'raw')]
#[AsPostMeta(key: 'last_login', objectType: 'user')]
final class Project extends Post {}
