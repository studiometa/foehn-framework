<?php

declare(strict_types=1);

// The lock tests use the database double of the framework tests.
require_once dirname(__DIR__, 2) . '/foehn/tests/helpers.php';

require_once __DIR__ . '/Support/wp-cli-utils.php';
require_once __DIR__ . '/Support/block-stubs.php';
require_once __DIR__ . '/Support/acf-stubs.php';
require_once __DIR__ . '/Support/term-stubs.php';
require_once __DIR__ . '/Support/menu-stubs.php';
require_once __DIR__ . '/Support/strings-stubs.php';
require_once __DIR__ . '/Support/review-stubs.php';
require_once __DIR__ . '/Support/declared-fields.php';

/**
 * A discovery runner that holds the given discoveries, as if it had scanned already.
 *
 * @param array<class-string<\Tempest\Discovery\Discovery>, \Tempest\Discovery\Discovery> $discoveries
 */
function translateDiscoveryRunner(array $discoveries = []): \Studiometa\Foehn\Discovery\DiscoveryRunner
{
    $runner = testDiscoveryRunner(new \Tempest\Container\GenericContainer());

    new ReflectionProperty(\Studiometa\Foehn\Discovery\DiscoveryRunner::class, 'discoveries')->setValue($runner, $discoveries);
    new ReflectionProperty(\Studiometa\Foehn\Discovery\DiscoveryRunner::class, 'discovered')->setValue($runner, true);

    return $runner;
}

/**
 * A translation run, with no Føhn block.
 */
function translateRun(\Studiometa\Foehn\Translate\Config\TranslationConfig $config): \Studiometa\Foehn\Translate\Run\TranslationRun
{
    return new \Studiometa\Foehn\Translate\Run\TranslationRun(
        $config,
        new \Studiometa\Foehn\Translate\Drivers\Translators(),
        new \Studiometa\Foehn\Translate\Content\FoehnBlocks(translateDiscoveryRunner()),
    );
}

/**
 * The messages that a command wrote to WP-CLI, by kind (log, success, warning, error).
 *
 * @return list<string>
 */
function translateCliMessages(string $kind): array
{
    $messages = [];

    foreach ($GLOBALS['wp_stub_calls'] as $call) {
        if ($call['function'] === 'wp_cli_' . $kind) {
            $messages[] = $call['args']['message'];
        }
    }

    return $messages;
}

/**
 * A new temporary directory.
 */
function translateTempDirectory(): string
{
    $directory = sys_get_temp_dir() . '/foehn-translate-tests/' . bin2hex(random_bytes(6));

    mkdir($directory, 0o777, true);

    return $directory;
}

/**
 * Remove a directory and its content.
 */
function translateRemoveDirectory(string $directory): void
{
    if (!is_dir($directory)) {
        return;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($items as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }

    rmdir($directory);
}

/**
 * The bytes of a `.mo` file, little endian, for the given translations and header lines.
 *
 * @param array<string, string> $entries The translation of each key. A plural key is `singular NUL plural`.
 */
function translateMoFile(
    array $entries,
    string $headers = "Language: fr_FR\nPlural-Forms: nplurals=2; plural=(n > 1);\n",
    bool $bigEndian = false,
): string {
    $word = $bigEndian ? 'N' : 'V';

    $entries = ['' => $headers] + $entries;
    ksort($entries);

    $count = count($entries);
    $originals = '';
    $translations = '';
    $originalTable = '';
    $translationTable = '';
    $start = 28 + 16 * $count;

    foreach ($entries as $original => $translation) {
        $originalTable .= pack($word . $word, strlen($original), $start + strlen($originals));
        $originals .= $original . "\0";
    }

    $start += strlen($originals);

    foreach ($entries as $translation) {
        $translationTable .= pack($word . $word, strlen($translation), $start + strlen($translations));
        $translations .= $translation . "\0";
    }

    return pack(str_repeat($word, 7), 0x950412de, 0, $count, 28, 28 + 8 * $count, 0, 28 + 16 * $count)
        . $originalTable
        . $translationTable
        . $originals
        . $translations;
}

/**
 * Run a callback with the PHP warnings turned off, for a test that makes a function fail on purpose.
 */
function quietly(callable $callback): mixed
{
    set_error_handler(static fn(): bool => true);

    try {
        return $callback();
    } finally {
        restore_error_handler();
    }
}
