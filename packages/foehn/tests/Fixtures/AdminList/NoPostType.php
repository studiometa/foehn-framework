<?php

declare(strict_types=1);

namespace Tests\Fixtures\AdminList;

use Studiometa\Foehn\Attributes\AsAdminColumn;

#[AsAdminColumn(key: 'orphan', label: 'Orphan', meta: 'orphan')]
final class NoPostType {}
