<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Translate;

use RuntimeException;

/**
 * A PHP file that returns an array: the translation memory and the `.l10n.php` files.
 *
 * It is written to a temporary file, then renamed, so a reader never sees half a file.
 *
 * @internal
 */
final class PhpFile
{
    /**
     * The array a file returns, or an empty array when the file is missing or returns something else.
     *
     * @return array<array-key, mixed>
     */
    public static function read(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }

        $data = include $path;

        return is_array($data) ? $data : [];
    }

    /**
     * Write an array atomically, and make PHP read the new file.
     *
     * @param array<array-key, mixed> $data
     *
     * @throws RuntimeException When the file cannot be written.
     */
    public static function write(string $path, array $data): void
    {
        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Cannot create the directory %s.', $directory));
        }

        $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';

        if (file_put_contents($temporary, self::export($data)) === false) {
            throw new RuntimeException(sprintf('Cannot write %s.', $temporary));
        }

        if (!rename($temporary, $path)) {
            unlink($temporary);

            throw new RuntimeException(sprintf('Cannot move %s to %s.', $temporary, $path));
        }

        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($path, true);
        }
    }

    /**
     * Run a function while this process holds the lock of a file, so two processes do not update it at once.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function locked(string $path, callable $callback): mixed
    {
        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Cannot create the directory %s.', $directory));
        }

        $lock = fopen($path . '.lock', 'c');

        if ($lock === false) {
            throw new RuntimeException(sprintf('Cannot open the lock file of %s.', $path));
        }

        try {
            flock($lock, LOCK_EX);

            return $callback();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * The code of a file that returns the array: `var_export()` with the short array syntax and no newline,
     * as WordPress writes its own `.l10n.php` files.
     *
     * @param array<array-key, mixed> $data
     */
    public static function export(array $data): string
    {
        return '<?php' . PHP_EOL . 'return ' . self::value($data) . ';' . PHP_EOL;
    }

    private static function value(mixed $value): string
    {
        if (!is_array($value)) {
            return var_export($value, true);
        }

        $entries = [];
        $isList = array_is_list($value);

        foreach ($value as $key => $item) {
            $entries[] = $isList ? self::value($item) : var_export($key, true) . '=>' . self::value($item);
        }

        return '[' . implode(',', $entries) . ']';
    }
}
