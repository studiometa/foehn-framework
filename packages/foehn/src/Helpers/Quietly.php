<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Helpers;

use Closure;

/**
 * Run a filesystem call, and keep its warning from the error handler of the site.
 *
 * A cache write or delete races with other requests: a flush empties a directory while
 * a request writes a file into it, and two purges delete the same file. The call then
 * returns false, and each caller handles that. PHP also emits a warning. That warning
 * is not an error of the site, but the error handler of the site can change it into an
 * exception, and an error tracker then reports it. A temporary error handler takes the
 * warning. Symfony Filesystem does the same.
 *
 * Used by the page cache, the nginx proxy cache purge and the verification report.
 */
final class Quietly
{
    /**
     * @template T
     *
     * @param Closure(): T $operation
     *
     * @return T
     */
    public static function run(Closure $operation): mixed
    {
        set_error_handler(static fn(): bool => true);

        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }
}
