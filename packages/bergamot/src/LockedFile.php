<?php

declare(strict_types=1);

namespace Studiometa\Foehn\Bergamot;

/**
 * A file that the lock file pins: where to get it and the SHA-256 of what is downloaded.
 */
final readonly class LockedFile
{
    /**
     * @param string $role `binary`, `model`, `lex`, `vocab`, `srcvocab` or `trgvocab`.
     * @param string|null $compression `gzip` when the download must be decompressed, null otherwise.
     */
    public function __construct(
        public string $role,
        public string $name,
        public string $url,
        public string $sha256,
        public ?string $compression = null,
    ) {}
}
