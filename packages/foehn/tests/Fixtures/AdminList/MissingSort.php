<?php

declare(strict_types=1);

namespace Tests\Fixtures\AdminList;

use Studiometa\Foehn\Attributes\AsAdminColumn;

#[AsAdminColumn(key: 'total', label: 'Total', meta: 'total', sort: 'sortByTotal', postType: 'post')]
final class MissingSort {}
