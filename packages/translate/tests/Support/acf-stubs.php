<?php

declare(strict_types=1);

// ACF answers from globals that a test sets: `acf_stub_groups` and `acf_stub_fields`.
if (!function_exists('acf_get_field_groups')) {
    /**
     * @param array<string, mixed> $filter
     *
     * @return array<int, array<string, mixed>>
     */
    function acf_get_field_groups(array $filter = []): array
    {
        return $GLOBALS['acf_stub_groups'] ?? [];
    }
}

if (!function_exists('acf_get_fields')) {
    /**
     * @param array<string, mixed> $group
     *
     * @return array<int, array<string, mixed>>
     */
    function acf_get_fields(array $group): array
    {
        return $GLOBALS['acf_stub_fields'] ?? [];
    }
}

if (!function_exists('acf_get_field')) {
    /**
     * @return array<string, mixed>|false
     */
    function acf_get_field(string $key): array|false
    {
        return $GLOBALS['wp_stub_acf_field'][$key] ?? false;
    }
}

if (!function_exists('acf_get_field_group')) {
    /**
     * @return array<string, mixed>|false
     */
    function acf_get_field_group(int|string $id): array|false
    {
        return $GLOBALS['wp_stub_acf_field_group'][$id] ?? false;
    }
}
