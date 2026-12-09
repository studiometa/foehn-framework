<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

use Composer\Util\ProcessExecutor;

/**
 * A three-way merge with `git merge-file`.
 *
 * Git is on each machine that has a project in a repository, and its merge is
 * the one that the developers already know how to resolve: the same algorithm and
 * the same conflict markers.
 */
final class GitMerger
{
    public function __construct(
        private readonly string $git = 'git',
    ) {}

    /**
     * Merge the change from `$base` to `$new` into `$current`.
     *
     * @param string $package The package that ships the file, for the labels of the conflict markers.
     */
    public function merge(string $current, string $base, string $new, string $package): MergeResult
    {
        $directory = sys_get_temp_dir() . '/foehn-scaffold-merge-' . bin2hex(random_bytes(6));
        mkdir($directory, 0o700, true);

        $paths = ['current' => $current, 'base' => $base, 'new' => $new];

        foreach ($paths as $name => $contents) {
            file_put_contents($directory . '/' . $name, $contents);
        }

        $process = new ProcessExecutor();
        $output = '';

        try {
            $code = $process->execute([
                $this->git,
                'merge-file',
                '-p',
                '-L',
                'project',
                '-L',
                $package . ' (previous version)',
                '-L',
                $package,
                $directory . '/current',
                $directory . '/base',
                $directory . '/new',
            ], $output);
        } finally {
            foreach (array_keys($paths) as $name) {
                unlink($directory . '/' . $name);
            }

            rmdir($directory);
        }

        // `git merge-file` exits with the number of conflicts, at most 127, and
        // with a negative number (255 for the shell) on an error. A conflict
        // always prints its markers: no output is a git that did not start.
        if ($code < 0 || $code > 127 || $code > 0 && $output === '') {
            throw new ScaffoldException(sprintf('git merge-file failed: %s', trim($process->getErrorOutput())));
        }

        return new MergeResult((string) $output, $code > 0);
    }
}
