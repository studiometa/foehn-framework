<?php

declare(strict_types=1);

namespace Tests\Fixtures\InspectApp;

use Studiometa\Foehn\Contracts\MigratesUp;

final class AddProductSku implements MigratesUp
{
    public string $name = '2026-11-30_add_product_sku';

    public function up(): void
    {
        wp_stub_record('migration_up', ['name' => $this->name]);
    }
}
