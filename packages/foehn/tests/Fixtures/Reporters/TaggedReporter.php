<?php

declare(strict_types=1);

namespace Tests\Fixtures\Reporters;

use Studiometa\Foehn\Contracts\ExceptionReporter;

/**
 * An interface, so discovery skips it.
 */
interface TaggedReporter extends ExceptionReporter {}
