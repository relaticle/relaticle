<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration\Migrations;

use Illuminate\Database\Migrations\Migration;
use Relaticle\CustomAttributes\Contracts\CustomsFieldsMigrators;

abstract class CustomFieldsMigration extends Migration
{
    protected CustomsFieldsMigrators $migrator;

    abstract public function up(): void;

    public function __construct()
    {
        $this->migrator = resolve(CustomsFieldsMigrators::class);
    }
}
