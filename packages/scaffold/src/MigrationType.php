<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

/**
 * How a migration runs.
 */
enum MigrationType: string
{
    /** A PHP script, run with the PHP of Composer in the project root. */
    case Php = 'php';

    /** A Rector configuration, run with `vendor/bin/rector process` of the project. */
    case Rector = 'rector';
}
