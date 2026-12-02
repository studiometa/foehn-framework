<?php

declare(strict_types=1);

use Studiometa\Foehn\PageCache\Purger;

use function Studiometa\Foehn\app;

/**
 * Edit a page with the page cache paused.
 *
 * Run by `PageCachePauseTest` through `wp eval-file`, with a mode and the page id as
 * its arguments:
 *
 * - `actions`: pause with the `foehn/page_cache/pause` action, edit, resume with the
 *   `foehn/page_cache/resume` action. Prints whether the Purger was paused during the
 *   edit.
 * - `no-commit`: edit in `Purger::pause()` with `commit: false`. Prints whether a change
 *   was recorded.
 *
 * One line of output, because `Site::wp()` hands back the last line of a command.
 */

/** @var list<string> $args */
$mode = $args[0] ?? 'actions';
$id = (int) ($args[1] ?? 0);

/** @var Purger $purger */
$purger = app(Purger::class);
$editPage = static function () use ($id): void {
    wp_update_post(['ID' => $id, 'post_content' => 'edited ' . uniqid()]);
};

if ($mode === 'no-commit') {
    echo $purger->pause($editPage, commit: false) ? 'changed' : 'unchanged';

    return;
}

do_action('foehn/page_cache/pause');
$editPage();
$paused = $purger->isPaused();
do_action('foehn/page_cache/resume');

echo $paused && !$purger->isPaused() ? 'paused' : 'not paused';
