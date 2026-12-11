<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Facades;

use Illuminate\Support\Facades\Facade;
use Relaticle\CustomAttributes\Filament\Integration\Builders\ExporterBuilder;
use Relaticle\CustomAttributes\Filament\Integration\Builders\FormBuilder;
use Relaticle\CustomAttributes\Filament\Integration\Builders\ImporterBuilder;
use Relaticle\CustomAttributes\Filament\Integration\Builders\InfolistBuilder;
use Relaticle\CustomAttributes\Filament\Integration\Builders\TableBuilder;
use Relaticle\CustomAttributes\Filament\Integration\CustomAttributesManager;

/**
 * @method static FormBuilder form()
 * @method static TableBuilder table()
 * @method static InfolistBuilder infolist()
 * @method static ImporterBuilder importer()
 * @method static ExporterBuilder exporter()
 *
 * @see CustomAttributesManager
 */
final class CustomAttributes extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return CustomAttributesManager::class;
    }
}
