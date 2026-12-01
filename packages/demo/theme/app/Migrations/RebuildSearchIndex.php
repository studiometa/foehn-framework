<?php

declare(strict_types=1);

namespace Demo\Migrations;

use Studiometa\Foehn\Contracts\MigratesUp;
use Studiometa\Foehn\Search\Indexer;

/**
 * Builds the search indexes again, so the venues that existed before PlaceDocument are in them.
 *
 * `Demo\Search\PlaceDocument` makes the venues searchable. foehn-search indexes a post
 * when it is saved, so the venues saved before this release are not in the index until
 * it is built again. `wp foehn-search reindex` does the same work: this calls the same
 * Indexer::rebuild().
 *
 * Idempotent: a rebuild empties each index and fills it from the published posts.
 *
 * On Fly, the entrypoint also builds the indexes at each boot, because they are files on
 * the disk of the machine and a deploy replaces it. So there the migration changes
 * nothing. It is for a copy of the demo whose index outlives a release, such as a ddev
 * site.
 */
final class RebuildSearchIndex implements MigratesUp
{
    public string $name = '2026-12-01_rebuild_search_index';

    public function __construct(
        private readonly Indexer $indexer,
    ) {}

    public function up(): void
    {
        $this->indexer->rebuild();
    }
}
