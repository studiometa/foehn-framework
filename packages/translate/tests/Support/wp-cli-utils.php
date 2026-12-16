<?php

declare(strict_types=1);

namespace WP_CLI\Utils;

/**
 * The table of WP-CLI, recorded with the other WP-CLI calls of the stubs.
 *
 * @param array<int, array<string, mixed>> $items
 * @param array<int, string> $fields
 */
function format_items(string $format, array $items, array $fields): void
{
    \wp_stub_record('wp_cli_table', compact('format', 'items', 'fields'));
}
