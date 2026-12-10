<?php

declare(strict_types=1);

namespace Tests\Fixtures\AdminList;

use Studiometa\Foehn\Attributes\AsAdminColumn;
use Studiometa\Foehn\Attributes\AsTimberModel;
use Timber\Post;

/**
 * A model for a post type registered elsewhere — core's `post`, here.
 */
#[AsTimberModel('post')]
#[AsAdminColumn(key: 'reading_time', label: 'Reading time', meta: 'reading_time')]
final class Article extends Post {}
