<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        $this->migrator->add('instance.id', (string) Str::uuid());
        $this->migrator->add('instance.latest_version');
        $this->migrator->add('instance.minimum_safe_version');
    }
};
