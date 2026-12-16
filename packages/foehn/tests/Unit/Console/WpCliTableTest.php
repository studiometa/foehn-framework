<?php

declare(strict_types=1);

namespace WP_CLI\Utils {
    if (!function_exists(__NAMESPACE__ . '\\format_items')) {
        /**
         * @param array<int, array<string, mixed>> $items
         * @param array<int, string> $fields
         */
        function format_items(string $format, array $items, array $fields): void
        {
            \wp_stub_record('wp_cli_format_items', compact('format', 'items', 'fields'));
        }
    }
}

namespace {
    use Studiometa\Foehn\Console\WpCli;

    beforeEach(function () {
        wp_stub_reset();
    });

    describe('WpCli::table', function () {
        it('prints a table by default', function () {
            new WpCli()->table([['a' => 1]], ['a']);

            expect(wp_stub_get_calls('wp_cli_format_items')[0]['args'])->toBe([
                'format' => 'table',
                'items' => [['a' => 1]],
                'fields' => ['a'],
            ]);
        });

        it('prints in the format that it is given', function () {
            new WpCli()->table([['a' => 1]], ['a'], 'json');

            expect(wp_stub_get_calls('wp_cli_format_items')[0]['args']['format'])->toBe('json');
        });
    });
}
