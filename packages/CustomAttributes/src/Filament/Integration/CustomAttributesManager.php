<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Filament\Integration;

use Relaticle\CustomAttributes\Filament\Integration\Builders\ExporterBuilder;
use Relaticle\CustomAttributes\Filament\Integration\Builders\FormBuilder;
use Relaticle\CustomAttributes\Filament\Integration\Builders\ImporterBuilder;
use Relaticle\CustomAttributes\Filament\Integration\Builders\InfolistBuilder;
use Relaticle\CustomAttributes\Filament\Integration\Builders\TableBuilder;

final class CustomAttributesManager
{
    public function table(): TableBuilder
    {
        return resolve(TableBuilder::class);
    }

    public function form(): FormBuilder
    {
        return new FormBuilder;
    }

    public function infolist(): InfolistBuilder
    {
        return resolve(InfolistBuilder::class);
    }

    public function importer(): ImporterBuilder
    {
        return new ImporterBuilder;
    }

    public function exporter(): ExporterBuilder
    {
        return resolve(ExporterBuilder::class);
    }
}
