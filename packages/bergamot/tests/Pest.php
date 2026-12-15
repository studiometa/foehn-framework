<?php

declare(strict_types=1);

/**
 * A new temporary directory.
 */
function bergamotTempDirectory(): string
{
    $directory = sys_get_temp_dir() . '/foehn-bergamot-tests/' . bin2hex(random_bytes(6));

    mkdir($directory, 0o777, true);

    return $directory;
}

/**
 * Remove a directory and its content.
 */
function bergamotRemoveDirectory(string $directory): void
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
 * A lock file with one binary and one pair, for the given contents. The hashes are those of the contents.
 *
 * @return array<string, mixed>
 */
function bergamotLockData(string $binary, string $model = '', ?string $tag = 'bergamot-engine-1', bool $gzip = false): array
{
    return [
        'engine' => [
            'tag' => $tag,
            'url' => 'https://example.test/{tag}/{file}',
            'binaries' => [
                'linux-x86_64' => ['file' => 'foehn-bergamot-linux-x86_64', 'sha256' => hash('sha256', $binary)],
                'linux-arm64' => ['file' => 'foehn-bergamot-linux-arm64', 'sha256' => null],
            ],
        ],
        'models' => [
            'url' => 'https://models.test/{location}',
            'pairs' => [
                'en-fr' => [
                    'version' => '1.0',
                    'files' => [
                        [
                            'role' => 'model',
                            'name' => 'model.enfr.intgemm.alphas.bin',
                            'location' => 'a/model.bin',
                            'sha256' => hash('sha256', $gzip ? gzencode($model) : $model),
                            ...($gzip ? ['compression' => 'gzip'] : []),
                        ],
                        ['role' => 'lex', 'name' => 'lex.50.50.enfr.s2t.bin', 'location' => 'a/lex.bin', 'sha256' => hash('sha256', 'lex')],
                        ['role' => 'vocab', 'name' => 'vocab.enfr.spm', 'location' => 'a/vocab.spm', 'sha256' => hash('sha256', 'vocab')],
                    ],
                ],
            ],
        ],
    ];
}
