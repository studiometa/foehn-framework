<?php

declare(strict_types=1);

namespace Tests\Fixtures\AdminList;

use Studiometa\Foehn\Attributes\AsAdminFilter;

#[AsAdminFilter(key: 'color', label: 'All colors', options: ['red' => 'Red'], postType: 'post')]
final class FilterWithoutTarget {}
