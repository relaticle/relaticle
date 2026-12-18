<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Filament;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\EnrichmentGate;
use Relaticle\Enrichment\Enums\AutofillMode;
use Relaticle\Enrichment\Enums\EnrichmentField;

final readonly class AutofillFormSection
{
    private const string MODE = 'settings.additional.'.AutofillSetting::KEY.'.mode';

    private const string FIELD = 'settings.additional.'.AutofillSetting::KEY.'.field';

    /** @return list<Component> */
    public static function components(): array
    {
        return [
            Grid::make(2)
                ->columnSpanFull()
                ->visible(static fn (Get $get, ?Model $record): bool => self::offered() && self::fields($get, $record) !== [])
                ->schema([
                    Radio::make(self::MODE)
                        ->label(__('enrichment::enrichment.autofill.label'))
                        ->options([
                            AutofillMode::Off->value => AutofillMode::Off->label(),
                            AutofillMode::Enrichment->value => AutofillMode::Enrichment->label(),
                        ])
                        ->inline()
                        ->live()
                        ->default(AutofillMode::Off->value)
                        ->afterStateHydrated(static function (Radio $component, mixed $state): void {
                            if (blank($state)) {
                                $component->state(AutofillMode::Off->value);
                            }
                        })
                        ->required(),
                    Select::make(self::FIELD)
                        ->label(__('enrichment::enrichment.autofill.field'))
                        ->options(static fn (Get $get, ?Model $record): array => array_column(
                            array_map(static fn (EnrichmentField $field): array => [$field->value, $field->label()], self::fields($get, $record)),
                            1,
                            0,
                        ))
                        ->visible(static fn (Get $get): bool => $get(self::MODE) === AutofillMode::Enrichment->value)
                        ->required(static fn (Get $get): bool => $get(self::MODE) === AutofillMode::Enrichment->value),
                ]),
        ];
    }

    private static function offered(): bool
    {
        $workspace = Filament::getTenant()?->getKey();
        $user = Filament::auth()->user();

        return is_string($workspace) && $user instanceof User && EnrichmentGate::allowance($workspace, $user) > 0;
    }

    /** @return list<EnrichmentField> */
    private static function fields(Get $get, ?Model $record): array
    {
        $type = $get('type');
        $entityType = $get('entity_type');

        return AutofillSetting::fieldsFor(
            is_string($entityType) ? $entityType : null,
            is_string($type) ? $type : null,
            $record?->getAttribute('code'),
        );
    }
}
