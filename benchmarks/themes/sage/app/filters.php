<?php

/**
 * Theme filters. Starter: App\Hooks\ThemeHooks.
 */

namespace App;

add_filter('excerpt_length', static fn(): int => 30);
add_filter('excerpt_more', static fn(): string => '…');
