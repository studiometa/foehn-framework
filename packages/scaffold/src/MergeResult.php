<?php

declare(strict_types=1);

namespace Studiometa\FoehnScaffold;

/**
 * The result of a three-way merge: the merged contents, with conflict markers when
 * the two changes touch the same lines.
 */
final readonly class MergeResult
{
    public function __construct(
        public string $contents,
        public bool $conflict,
    ) {}
}
