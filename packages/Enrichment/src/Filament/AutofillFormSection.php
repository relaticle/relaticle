<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Filament;

use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\AutofillType;
use Relaticle\Enrichment\Enums\EnrichedAttribute;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Queries\RecordFactsQuery;

final readonly class AutofillFormSection
{
    private const string PATH = 'settings.additional.'.AutofillSetting::KEY;

    private const string ENABLED = self::PATH.'.enabled';

    private const string TYPE = self::PATH.'.type';

    private const string PROMPT = self::PATH.'.prompt';

    /** @return list<Component> */
    public static function components(): array
    {
        $on = static fn (Get $get): bool => $get(self::ENABLED) === true;

        return [
            Grid::make(1)
                ->columnSpanFull()
                ->visible(static fn (Get $get, ?Model $record): bool => self::types($get, $record) !== [])
                ->schema([
                    Toggle::make(self::ENABLED)
                        ->label(__('enrichment::enrichment.autofill.enable'))
                        ->live()
                        ->afterStateHydrated(static function (Set $set, ?Model $record): void {
                            if ($record instanceof CustomAttribute) {
                                self::fill($set, AutofillSetting::of($record));
                            }
                        })
                        ->afterStateUpdated(static function (Get $get, Set $set, ?Model $record, mixed $state): void {
                            if ($state === true && ! self::chosen($get) instanceof AutofillType) {
                                $set(self::TYPE, self::types($get, $record)[0]->value ?? null);
                            }
                        }),
                    Select::make(self::TYPE)
                        ->label(__('enrichment::enrichment.autofill.type'))
                        ->options(static fn (Get $get, ?Model $record): array => array_combine(
                            array_map(static fn (AutofillType $type): string => $type->value, self::types($get, $record)),
                            array_map(static fn (AutofillType $type): string => $type->label(), self::types($get, $record)),
                        ))
                        ->selectablePlaceholder(false)
                        ->live()
                        ->visible($on)
                        ->required($on),
                    ...self::prompt(),
                    ...self::checkboxes(),
                    Hidden::make(self::PATH.'.every_attribute'),
                ]),
        ];
    }

    /** @return list<Component> */
    private static function prompt(): array
    {
        $typed = static fn (Get $get): bool => self::chosen($get) instanceof AutofillType;

        return [
            Textarea::make(self::PROMPT)
                ->label(__('enrichment::enrichment.autofill.prompt'))
                ->placeholder(static fn (Get $get): ?string => self::chosen($get)?->placeholder())
                ->helperText(static fn (Get $get): ?string => self::chosen($get)?->help())
                ->rows(3)
                ->maxLength(AutofillSetting::MAX_PROMPT)
                ->visible($typed)
                ->required(static fn (Get $get): bool => self::chosen($get)?->requiresPrompt() === true),
            Select::make('autofill_variable')
                ->label(__('enrichment::enrichment.autofill.use_variable'))
                ->options(static fn (Get $get, ?Model $record): array => self::variables($get, $record))
                ->searchable()
                ->dehydrated(false)
                ->live()
                ->visible($typed)
                ->afterStateUpdated(static function (Get $get, Set $set, mixed $state): void {
                    if (is_string($state) && $state !== '') {
                        $set(self::PROMPT, rtrim((string) $get(self::PROMPT)).' {{'.$state.'}}');
                    }
                    $set('autofill_variable', null);
                }),
        ];
    }

    /** @return list<Component> */
    private static function checkboxes(): array
    {
        $is = static fn (AutofillType $type): Closure => static fn (Get $get): bool => self::chosen($get) === $type;

        return [
            Checkbox::make(self::PATH.'.confidence')
                ->label(__('enrichment::enrichment.autofill.show_confidence'))
                ->default(true)
                ->visible($is(AutofillType::WebAgent)),
            Checkbox::make(self::PATH.'.new_options')
                ->label(__('enrichment::enrichment.autofill.new_options'))
                ->default(false)
                ->visible($is(AutofillType::Classify)),
        ];
    }

    private static function chosen(Get $get): ?AutofillType
    {
        return $get(self::ENABLED) === true ? AutofillType::tryFrom((string) $get(self::TYPE)) : null;
    }

    // Older settings read through the setting, so the form shows them in the current shape.
    private static function fill(Set $set, AutofillSetting $setting): void
    {
        foreach ($setting->stored() + ['confidence' => true, 'new_options' => false, 'every_attribute' => null] as $key => $value) {
            $set(self::PATH.'.'.$key, $value);
        }
    }

    /** @return list<AutofillType> */
    private static function types(Get $get, ?Model $record): array
    {
        $workspace = Filament::getTenant();
        $type = $get('type');
        $entityType = $get('entity_type');
        if (! $workspace instanceof Workspace || ! Filament::auth()->user() instanceof User
            || ! AttributesAutofill::supports(is_string($entityType) ? $entityType : null, is_string($type) ? $type : null, $record?->getAttribute('code'))
            || ($record instanceof CustomAttribute && EnrichedAttribute::marks($record))
            || ! AttributesAutofill::allowed($workspace->getKey())) {
            return [];
        }

        return AttributesAutofill::types($workspace, is_string($type) ? $type : null);
    }

    /** @return array<string, string> */
    private static function variables(Get $get, ?Model $record): array
    {
        $attribute = $record instanceof CustomAttribute ? $record : new CustomAttribute()->forceFill([
            'tenant_id' => Filament::getTenant()?->getKey(),
            'entity_type' => $get('entity_type'),
        ]);

        return resolve(RecordFactsQuery::class)->variables($attribute);
    }
}
