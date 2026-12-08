<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Upgrade;

use RuntimeException;

/**
 * The package versions of the `composer.lock` of the last commit.
 *
 * After `composer update`, the working tree has the new lock and the last commit the
 * old one: the difference is the update to read about. Git gives the old file, so the
 * project needs Git and a committed lock.
 */
final readonly class CommittedLock
{
    /**
     * @return array<string, string> Package name → version, as the lock gives it.
     * @throws RuntimeException When Git cannot give the file.
     */
    public static function versions(string $root): array
    {
        // `./` makes the path relative to the project root, which can be a
        // directory of the repository.
        $pipes = [];
        $process = proc_open(
            ['git', '-C', $root, 'show', 'HEAD:./composer.lock'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $stdout = $pipes[1] ?? null;
        $stderr = $pipes[2] ?? null;

        if (!is_resource($process) || !is_resource($stdout) || !is_resource($stderr)) {
            throw new RuntimeException('Could not run git.');
        }

        $output = (string) stream_get_contents($stdout);
        $error = trim((string) stream_get_contents($stderr));
        fclose($stdout);
        fclose($stderr);

        if (proc_close($process) !== 0) {
            throw new RuntimeException(sprintf(
                'Git could not give the composer.lock of the last commit%s',
                $error === '' ? '.' : ': ' . $error,
            ));
        }

        $lock = json_decode($output, true);

        if (!is_array($lock)) {
            throw new RuntimeException('The composer.lock of the last commit is not valid JSON.');
        }

        $versions = [];

        foreach (['packages', 'packages-dev'] as $key) {
            $packages = $lock[$key] ?? [];

            foreach (is_array($packages) ? $packages : [] as $package) {
                $name = is_array($package) ? $package['name'] ?? null : null;
                $version = is_array($package) ? $package['version'] ?? null : null;

                if (is_string($name) && is_string($version)) {
                    $versions[$name] = $version;
                }
            }
        }

        return $versions;
    }
}
