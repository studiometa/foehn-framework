<?php

declare(strict_types=1);

/**
 * A template that declares the `posts` section twice, rendered with `Timber::compile_string()`.
 *
 * Run by `LoggerTest` through `wp eval-file`. The first declaration is lazy, so it
 * renders a placeholder and needs no context. The second one is the duplicate.
 */

\Timber\Timber::compile_string("{{ foehn_section('posts', {}, true) }}{{ foehn_section('posts') }}");

echo 'rendered';
