<?php

declare(strict_types=1);

namespace Tests\Fixtures\AdminList;

use Studiometa\Foehn\Attributes\AsAdminColumn;
use Timber\Post;

/**
 * A base a theme's models extend. Its declarations belong to them, not to it.
 */
#[AsAdminColumn(key: 'inherited', label: 'Inherited', meta: 'inherited', postType: 'post')]
abstract class AbstractBase extends Post {}
