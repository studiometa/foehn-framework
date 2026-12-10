<?php

declare(strict_types=1);

namespace Tests\Fixtures\AdminList;

use Studiometa\Foehn\Attributes\AsAdminColumn;

#[AsAdminColumn(key: 'total', label: 'Total', render: 'total', sortable: true, postType: 'post')]
final class SortableWithoutKey
{
    public static function total(int $postId): string
    {
        return (string) $postId;
    }
}
