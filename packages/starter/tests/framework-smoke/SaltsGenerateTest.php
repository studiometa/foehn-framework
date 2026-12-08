<?php

declare(strict_types=1);

use Studiometa\Foehn\Smoke\Support\Site;

/**
 * `wp foehn salts:generate --yes`, the way a deploy runs it: in production, each time.
 *
 * It writes to a file of its own, so the keys of the site stay as they are.
 */

const SALTS_SMOKE_FILE = '/tmp/foehn-salts-smoke.env';

afterEach(function () {
    Site::run('rm -f ' . SALTS_SMOKE_FILE);
});

it('writes the missing keys in production, and nothing the second time', function () {
    $command = 'env WP_ENVIRONMENT_TYPE=production wp foehn salts:generate --yes --file=' . SALTS_SMOKE_FILE . ' < /dev/null';

    $first = Site::run($command);
    $written = Site::run('cat ' . SALTS_SMOKE_FILE)['output'];
    $second = Site::run($command);

    expect($first['status'])->toBe(0, $first['output']);
    expect($first['output'])->toContain('Wrote 8 security keys to ' . SALTS_SMOKE_FILE . '.');
    expect($second['status'])->toBe(0, $second['output']);
    expect($second['output'])->toContain('Nothing to do.');
    expect(Site::run('cat ' . SALTS_SMOKE_FILE)['output'])->toBe($written);
});
