<?php

declare(strict_types=1);

namespace Tests\Fixtures\AdminList;

use Studiometa\Foehn\Attributes\AsAdminColumn;

/**
 * A plain class that names the post type of its column.
 */
#[AsAdminColumn(key: 'template', label: 'Template', meta: '_wp_page_template', postType: 'page')]
final class PageColumns {}
