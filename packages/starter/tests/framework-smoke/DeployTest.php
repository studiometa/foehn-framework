<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `wp foehn deploy`, against a real WordPress.
 *
 * The site is not production, so the verify step does not run: the production profile
 * fails on a development site, on purpose.
 */

it('lists the steps of a production deploy, and runs nothing, with --dry-run', function () {
    $result = Site::run('env WP_ENVIRONMENT_TYPE=production wp foehn deploy --dry-run < /dev/null');

    expect($result['status'])->toBe(0, $result['output']);
    expect($result['output'])
        ->toContain(implode("\n", [
            'Would run, in order:',
            '  1. wp foehn salts:generate --yes',
            '  2. wp core update-db',
            '  3. wp foehn migrate --force',
            '  4. wp foehn discovery:clear',
            '  5. wp foehn cache:clear',
            '  6. wp foehn verify --profile=production',
        ]));
});

it('runs each step in order, and skips verify outside production', function () {
    $result = Site::run('wp foehn deploy < /dev/null');

    expect($result['status'])->toBe(0, $result['output']);
    expect($result['output'])->toContain('[1/5] wp foehn salts:generate --yes');
    expect($result['output'])->toContain('[2/5] wp core update-db');
    expect($result['output'])->toContain('[3/5] wp foehn migrate --force');
    expect($result['output'])->toContain('[4/5] wp foehn discovery:clear');
    expect($result['output'])->toContain('[5/5] wp foehn cache:clear');
    expect($result['output'])->toContain('Skipped: wp foehn verify');
    expect($result['output'])->toContain('Deploy steps done (5).');
});
