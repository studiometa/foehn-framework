<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Verification;

/**
 * What one check, or a whole report, concluded.
 *
 * `Warn` and `Ignored` do not decide the exit status either. `Warn` is a finding a
 * project should act on but that does not make the site unsafe: the production
 * profile uses it for a site with no error reporting at all. `Ignored` is a finding
 * that stays in the report where somebody can read it: the updates profile uses it
 * for diagnostics raised inside the WP-CLI Phar, which no project can act on.
 */
enum VerificationStatus: string
{
    case Pass = 'pass';

    case Warn = 'warn';

    case Fail = 'fail';

    case Ignored = 'ignored';
}
