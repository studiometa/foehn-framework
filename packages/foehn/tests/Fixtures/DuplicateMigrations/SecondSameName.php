<?php

declare(strict_types=1);

namespace Tests\Fixtures\DuplicateMigrations;

use Studiometa\Foehn\Contracts\MigratesUp;

final class SecondSameName implements MigratesUp
{
    public string $name = '2026-11-02_same_name';

    public function up(): void
    {
        wp_stub_record('migration_up', ['name' => $this->name]);
    }
}
