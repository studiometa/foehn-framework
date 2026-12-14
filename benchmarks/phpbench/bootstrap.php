<?php

/**
 * PHPBench bootstrap, required before each benchmark file.
 *
 * It loads only the classes of this folder. The autoloader of PHPBench (in
 * /bench/tool) is never loaded in a benchmark process: its packages (psr/log,
 * symfony/*) would be a second copy next to the ones of the theme.
 */

declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Studiometa\\Foehn\\Benchmarks\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_file($file)) {
        require $file;
    }
});
