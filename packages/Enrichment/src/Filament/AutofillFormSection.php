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
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Icon;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\IconSize;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\AutofillType;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Queries\RecordFactsQuery;

final readonly class AutofillFormSection
{
    private const string PATH = 'settings.additional.'.AutofillSetting::KEY;

    private const string ENABLED = self::PATH.'.enabled';

    private const string TYPE = self::PATH.'.type';

    private const string PROMPT = self::PATH.'.prompt';

    private const string EVERY_ATTRIBUTE = self::PATH.'.every_attribute';

    /** @return list<Component> */
    public static function components(): array
    {
        return [
            Section::make(__('enrichment::enrichment.autofill.enable'))
                ->label(__('enrichment::enrichment.autofill.section'))
                ->icon('lucide-sparkles')
                ->iconSize(IconSize::Small)
                ->compact()
                ->columnSpanFull()
                ->extraAttributes(['class' => 'fi-autofill-card'])
                ->visible(static fn (Get $get, ?Model $record): bool => self::types($get, $record) !== [])
                ->afterHeader([self::toggle()])
                ->schema(self::fields()),
        ];
    }

    // The column's settings panel edits an attribute that already fills with AI, so it has no switch.
    /** @return list<Component> */
    public static function panel(): array
    {
        return [
            Hidden::make(self::ENABLED)->afterStateHydrated(self::hydrate(...)),
            ...self::fields(),
        ];
    }

    /** @return list<Component> */
    private static function fields(): array
    {
        return [
            self::type(),
            self::prompt(),
            ...self::checkboxes(),
            Hidden::make(self::EVERY_ATTRIBUTE)
                ->dehydrated(static fn (Get $get): bool => self::readsEveryAttribute($get)),
        ];
    }

    private static function hydrate(Set $set, ?Model $record): void
    {
        if ($record instanceof CustomAttribute) {
            self::fill($set, AutofillSetting::of($record));
        }
    }

    private static function toggle(): Toggle
    {
        return Toggle::make(self::ENABLED)
            ->label(__('enrichment::enrichment.autofill.enable'))
            ->hiddenLabel()
            ->live()
            ->afterStateHydrated(self::hydrate(...))
            ->afterStateUpdated(static function (Get $get, Set $set, ?Model $record, mixed $state): void {
                if ($state === true && ! self::chosen($get, $record) instanceof AutofillType) {
                    $set(self::TYPE, self::types($get, $record)[0]->value ?? null);
                }
            });
    }

    private static function type(): Select
    {
        return Select::make(self::TYPE)
            ->label(__('enrichment::enrichment.autofill.type'))
            ->options(static function (Get $get, Set $set, ?Model $record): array {
                $offered = self::types($get, $record);

                if ($get(self::ENABLED) === true && ! in_array(AutofillType::tryFrom((string) $get(self::TYPE)), $offered, true)) {
                    $set(self::TYPE, $offered[0]->value ?? null);
                }

                return collect($offered)
                    ->mapWithKeys(static fn (AutofillType $type): array => [$type->value => view('enrichment::autofill-type', ['type' => $type])->render()])
                    ->all();
            })
            ->allowHtml()
            ->native(false)
            ->selectablePlaceholder(false)
            ->extraAttributes(['class' => 'fi-autofill-type-select'])
            ->live()
            ->visible(static fn (Get $get): bool => $get(self::ENABLED) === true)
            ->required(static fn (Get $get): bool => $get(self::ENABLED) === true)
            ->markAsRequired(false);
    }

    private static function prompt(): PromptEditor
    {
        return PromptEditor::make(self::PROMPT)
            ->label(__('enrichment::enrichment.autofill.prompt'))
            ->afterLabel(static fn (Get $get, ?Model $record): array => [
                Icon::make('lucide-info')
                    ->tooltip(self::chosen($get, $record)?->help())
                    ->extraAttributes(['class' => 'fi-autofill-prompt-info']),
            ])
            ->variables(static fn (Get $get, ?Model $record): array => resolve(RecordFactsQuery::class)->tree(self::attribute($get, $record)))
            ->placeholder(static fn (Get $get, ?Model $record): ?string => self::chosen($get, $record)?->placeholder())
            ->helperText(static fn (Get $get): ?string => self::readsEveryAttribute($get)
                ? (string) __('enrichment::enrichment.autofill.reads_every_attribute')
                : null)
            ->maxLength(AutofillSetting::MAX_PROMPT)
            ->visible(static fn (Get $get, ?Model $record): bool => self::chosen($get, $record) instanceof AutofillType)
            ->required(static fn (Get $get, ?Model $record): bool => self::chosen($get, $record)?->requiresPrompt() === true)
            ->markAsRequired(false);
    }

    /** @return list<Component> */
    private static function checkboxes(): array
    {
        $is = static fn (AutofillType $type): Closure => static fn (Get $get, ?Model $record): bool => self::chosen($get, $record) === $type;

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

    // A converted setting keeps reading every attribute until the member names one as a variable.
    private static function readsEveryAttribute(Get $get): bool
    {
        return $get(self::EVERY_ATTRIBUTE) === true && preg_match(AutofillSetting::VARIABLE, (string) $get(self::PROMPT)) !== 1;
    }

    private static function chosen(Get $get, ?Model $record): ?AutofillType
    {
        if ($get(self::ENABLED) !== true) {
            return null;
        }

        $offered = self::types($get, $record);
        $type = AutofillType::tryFrom((string) $get(self::TYPE));

        return $type instanceof AutofillType && in_array($type, $offered, true) ? $type : ($offered[0] ?? null);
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
            || ($record instanceof CustomAttribute && ! AttributesAutofill::offers($record))
            || $get('settings.encrypted') === true
            || ! AttributesAutofill::allowed($workspace->getKey())) {
            return [];
        }

        return AttributesAutofill::types($workspace, is_string($type) ? $type : null, $record instanceof CustomAttribute ? AutofillSetting::of($record)->type : null);
    }

    private static function attribute(Get $get, ?Model $record): CustomAttribute
    {
        return $record instanceof CustomAttribute ? $record : new CustomAttribute()->forceFill([
            'tenant_id' => Filament::getTenant()?->getKey(),
            'entity_type' => $get('entity_type'),
        ]);
    }
}
