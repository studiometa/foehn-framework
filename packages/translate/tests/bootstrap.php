<?php

declare(strict_types=1);

// The WordPress function stubs of the framework. This suite runs from the monorepo, where they sit next door.
require_once dirname(__DIR__, 2) . '/foehn/tests/wp-stubs.php';

// Polylang and WPML answer from globals that a test sets: the content tests need an active plugin.
require_once dirname(__DIR__, 2) . '/foehn/tests/polylang-stubs.php';
require_once dirname(__DIR__, 2) . '/foehn/tests/wpml-stubs.php';

// In the monorepo, vendor/ is at the repository root.
require_once dirname(__DIR__, 3) . '/vendor/autoload.php';
