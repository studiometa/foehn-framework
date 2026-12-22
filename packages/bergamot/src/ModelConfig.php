<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Bergamot;

/**
 * The Marian configuration of a language pair.
 *
 * The file names are relative to the configuration, with `relative-paths: true`: the engine finds them next
 * to it. So the models still work when the project moves, for example when Composer runs on the host and
 * PHP in a container, or when a build copies the project to a server.
 */
final class ModelConfig
{
    /**
     * @param list<LockedFile> $files The files of the pair.
     */
    public static function render(array $files): string
    {
        $byRole = [];

        foreach ($files as $file) {
            $byRole[$file->role] = $file->name;
        }

        $shared = $byRole['vocab'] ?? null;
        $vocabs = $shared !== null ? [$shared, $shared] : [$byRole['srcvocab'] ?? '', $byRole['trgvocab'] ?? ''];

        $lines = ['relative-paths: true', 'models:', '  - ' . ($byRole['model'] ?? ''), 'vocabs:'];

        foreach ($vocabs as $vocab) {
            $lines[] = '  - ' . $vocab;
        }

        $lines[] = 'shortlist:';
        $lines[] = '  - ' . ($byRole['lex'] ?? '');
        $lines[] = '  - false';

        return implode("\n", [
            ...$lines,
            'beam-size: 1',
            'normalize: 1.0',
            'word-penalty: 0',
            'max-length-break: 128',
            'mini-batch-words: 1024',
            'workspace: 128',
            'max-length-factor: 2.0',
            'skip-cost: true',
            'cpu-threads: 0',
            'quiet: true',
            'quiet-translation: true',
            'gemm-precision: int8shiftAlphaAll',
            'alignment: soft',
            '',
        ]);
    }
}
