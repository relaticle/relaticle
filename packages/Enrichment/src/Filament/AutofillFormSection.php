<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Filament;

use App\Models\CustomAttribute;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\AutofillMode;
use Relaticle\Enrichment\Enums\EnrichedAttribute;
use Relaticle\Enrichment\Kinds\AttributesAutofill;

final readonly class AutofillFormSection
{
    public const array TEMPLATES = ['summarize', 'describe', 'news'];

    private const string MODE = 'settings.additional.'.AutofillSetting::KEY.'.mode';

    private const string PROMPT = 'settings.additional.'.AutofillSetting::KEY.'.prompt';

    private const string WEB = 'settings.additional.'.AutofillSetting::KEY.'.web';

    /** @return list<Component> */
    public static function components(): array
    {
        $is = static fn (AutofillMode $mode): Closure => static fn (Get $get): bool => $get(self::MODE) === $mode->value;

        return [
            Grid::make(2)
                ->columnSpanFull()
                ->visible(static fn (Get $get, ?Model $record): bool => count(self::modes($get, $record)) > 1)
                ->schema([
                    Radio::make(self::MODE)
                        ->label(__('enrichment::enrichment.autofill.label'))
                        ->options(static fn (Get $get, ?Model $record): array => array_combine(
                            array_map(static fn (AutofillMode $mode): string => $mode->value, self::modes($get, $record)),
                            array_map(static fn (AutofillMode $mode): string => $mode->label(), self::modes($get, $record)),
                        ))
                        ->inline()
                        ->live()
                        ->default(AutofillMode::Off->value)
                        ->afterStateHydrated(static function (Radio $component, mixed $state): void {
                            if (blank($state)) {
                                $component->state(AutofillMode::Off->value);
                            }
                        })
                        ->required(),
                    ...self::ai($is(AutofillMode::Ai)),
                ]),
        ];
    }

    /** @return list<Component> */
    private static function ai(Closure $chosen): array
    {
        return [
            Select::make('autofill_template')
                ->label(__('enrichment::enrichment.autofill.template'))
                ->options(array_combine(self::TEMPLATES, array_map(
                    static fn (string $template): string => __("enrichment::enrichment.autofill.templates.{$template}.label"),
                    self::TEMPLATES,
                )))
                ->dehydrated(false)
                ->live()
                ->afterStateUpdated(static function (Set $set, mixed $state): void {
                    if (is_string($state) && in_array($state, self::TEMPLATES, true)) {
                        $set(self::PROMPT, __("enrichment::enrichment.autofill.templates.{$state}.prompt"));
                    }
                })
                ->visible($chosen),
            Textarea::make(self::PROMPT)
                ->label(__('enrichment::enrichment.autofill.prompt'))
                ->rows(3)
                ->maxLength(AutofillSetting::MAX_PROMPT)
                ->columnSpanFull()
                ->visible($chosen)
                ->required($chosen),
            Toggle::make(self::WEB)
                ->label(__('enrichment::enrichment.autofill.web'))
                ->helperText(__('enrichment::enrichment.autofill.web_help'))
                ->columnSpanFull()
                ->visible($chosen),
        ];
    }

    /** @return list<AutofillMode> */
    private static function modes(Get $get, ?Model $record): array
    {
        $workspace = Filament::getTenant()?->getKey();
        $user = Filament::auth()->user();
        if (! is_string($workspace) || ! $user instanceof User) {
            return [AutofillMode::Off];
        }

        $type = $get('type');
        $entityType = $get('entity_type');
        $ai = AttributesAutofill::supports(is_string($entityType) ? $entityType : null, is_string($type) ? $type : null, $record?->getAttribute('code'))
            && (! $record instanceof CustomAttribute || ! EnrichedAttribute::marks($record))
            && AttributesAutofill::allowed($workspace);

        return $ai ? [AutofillMode::Off, AutofillMode::Ai] : [AutofillMode::Off];
    }
}
