<?php

declare(strict_types=1);

namespace Tests\Fixtures\PostMeta;

use Studiometa\Foehn\Attributes\AsPostMeta;
use Studiometa\Foehn\Translations\TranslationMode;
use Timber\User;

#[AsPostMeta(key: 'bio', objectType: 'user', translation: TranslationMode::Translate)]
final class TranslatedUserMeta extends User {}
