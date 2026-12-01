<?php

declare(strict_types=1);

namespace Tests\Fixtures\Migrations;

use Studiometa\Foehn\Contracts\MigratesUp;

final class MoveShopOption implements MigratesUp
{
    public string $name = '2026-11-10_move_shop_option';

    public function up(): void
    {
        wp_stub_record('migration_up', ['name' => $this->name]);
    }
}
