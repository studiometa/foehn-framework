<?php

declare(strict_types=1);

namespace Tests\Fixtures\AdminList;

use Studiometa\Foehn\Attributes\AsAdminColumn;

#[AsAdminColumn(key: 'total', label: 'Total', render: 'totalColumn', postType: 'post')]
final class MissingRender {}
