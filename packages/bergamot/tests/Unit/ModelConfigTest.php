<?php

declare(strict_types=1);

use Studiometa\Foehn\Bergamot\LockedFile;
use Studiometa\Foehn\Bergamot\ModelConfig;

it('writes the configuration of a pair with a shared vocabulary', function () {
    $hash = str_repeat('a', 64);
    $config = ModelConfig::render('/m/en-fr', [
        new LockedFile('model', 'model.enfr.intgemm.alphas.bin', 'u', $hash),
        new LockedFile('lex', 'lex.50.50.enfr.s2t.bin', 'u', $hash),
        new LockedFile('vocab', 'vocab.enfr.spm', 'u', $hash),
    ]);

    expect($config)->toStartWith(
        "models:\n  - /m/en-fr/model.enfr.intgemm.alphas.bin\nvocabs:\n  - /m/en-fr/vocab.enfr.spm\n  - /m/en-fr/vocab.enfr.spm\n"
        . "shortlist:\n  - /m/en-fr/lex.50.50.enfr.s2t.bin\n  - false\nbeam-size: 1\n",
    )->and($config)->toEndWith("alignment: soft\n")->toContain("gemm-precision: int8shiftAlphaAll\n");
});

it('writes the configuration of a pair with a vocabulary for each language', function () {
    $hash = str_repeat('a', 64);
    $config = ModelConfig::render('/m/en-ja', [
        new LockedFile('model', 'model.enja.intgemm.alphas.bin', 'u', $hash),
        new LockedFile('lex', 'lex.50.50.enja.s2t.bin', 'u', $hash),
        new LockedFile('srcvocab', 'srcvocab.enja.spm', 'u', $hash),
        new LockedFile('trgvocab', 'trgvocab.enja.spm', 'u', $hash),
    ]);

    expect($config)->toContain("vocabs:\n  - /m/en-ja/srcvocab.enja.spm\n  - /m/en-ja/trgvocab.enja.spm\n");
});

