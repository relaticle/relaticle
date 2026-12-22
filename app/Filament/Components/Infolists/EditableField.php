<?php

declare(strict_types=1);

namespace App\Filament\Components\Infolists;

use App\Actions\Company\UpdateCompany;
use App\Actions\Opportunity\UpdateOpportunity;
use App\Actions\People\UpdatePeople;
use App\Enums\CustomAttributeType;
use App\Filament\Components\Tables\ColumnHeaderLabel;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\Entry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Relaticle\CustomAttributes\Facades\CustomAttributes;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\MultiValueInput\MultiValueInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\PhoneInput\PhoneInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RecordSelectInput\RecordSelectInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RelationshipPicker\RelationshipPickerComponent;

final readonly class EditableField
{
    public const string ACTION = 'editField';

    private const string CUSTOM_PREFIX = 'custom_attributes.';

    private const array NATIVE = [
        Company::class => ['accountOwner.name' => 'account_owner_id'],
        People::class => ['company.name' => 'company_id'],
        Opportunity::class => ['company.name' => 'company_id', 'contact.name' => 'contact_id'],
    ];

    public function __construct(
        public string $key,
        public ?string $column,
        public ?CustomAttribute $customAttribute,
    ) {}

    public static function resolve(Company|People|Opportunity $record, string $key): ?self
    {
        $column = self::NATIVE[$record::class][$key] ?? null;

        if ($column !== null) {
            return new self($key, $column, null);
        }

        if (! str_starts_with($key, self::CUSTOM_PREFIX)) {
            return null;
        }

        $code = substr($key, strlen(self::CUSTOM_PREFIX));

        $customAttribute = resolve(WorkspaceCustomAttributes::class)
            ->forEntity((string) $record->workspace_id, $record->getMorphClass())
            ->first(fn (CustomAttribute $field): bool => $field->active && $field->code === $code && ! $field->settings->read_only);

        return $customAttribute === null ? null : new self($key, null, $customAttribute);
    }

    public static function canEdit(Company|People|Opportunity $record): bool
    {
        return Gate::allows('update', $record);
    }

    public static function lockedReason(Company|People|Opportunity $record): ?string
    {
        $response = Gate::inspect('update', $record);

        return $response->allowed() ? null : $response->message();
    }

    public static function decorate(Entry $entry, Company|People|Opportunity $record): Entry
    {
        $key = $entry->getName();
        $field = self::resolve($record, $key);

        if (! $field instanceof self) {
            return self::isReadOnly($record, $key) ? $entry->afterContent(new HtmlString(self::lock())) : $entry;
        }

        $pencil = svg('lucide-pencil', 'fi-editable-pencil size-menu-icon')->toHtml().svg('lucide-check', 'fi-editable-saved size-menu-icon')->toHtml();

        if ($entry instanceof TextEntry && $field->clampsInReadState()) {
            $entry->lineClamp(1);
            $pencil = '<span class="fi-editable-actions">'.self::expandButton().$pencil.'</span>';
        }
        $attributes = ['data-editable-field' => $key, 'data-loaded-at' => $record->updated_at?->toIso8601String()];

        if ($entry instanceof RecordChipEntry) {
            $attributes['class'] = 'fi-editable-linked';
        }

        return $entry
            ->placeholder(fn (Entry $component): Htmlable => new HtmlString(
                svg('lucide-plus', 'fi-editable-add-icon')->toHtml().'<span class="truncate">'.e(__('filament/record-page.inline_edit.add', ['field' => ColumnHeaderLabel::text($component->getLabel())])).'</span>',
            ))
            ->afterContent(new HtmlString($pencil))
            ->entryWrapperView('filament.app.inline-edit-entry')
            ->extraEntryWrapperAttributes($attributes, merge: true);
    }

    private static function isReadOnly(Company|People|Opportunity $record, string $key): bool
    {
        return str_starts_with($key, self::CUSTOM_PREFIX) && resolve(WorkspaceCustomAttributes::class)
            ->forEntity((string) $record->workspace_id, $record->getMorphClass())
            ->contains(fn (CustomAttribute $field): bool => $field->active && $field->code === substr($key, strlen(self::CUSTOM_PREFIX)) && $field->settings->read_only);
    }

    private static function lock(): string
    {
        $reason = __('filament/record-page.inline_edit.read_only');

        return '<span class="fi-editable-locked" tabindex="0" role="img" aria-label="'.e($reason).'"'
            .' x-tooltip="{ content: '.e(Js::from($reason)).', theme: $store.theme }">'
            .svg('lucide-lock', 'size-menu-icon')->toHtml()
            .'</span>';
    }

    private static function expandButton(): string
    {
        $labels = Js::from(['all' => __('filament/record-page.show_all'), 'less' => __('filament/record-page.show_less')]);

        return '<button type="button" class="fi-editable-expand" x-show="clamped || expanded" x-cloak'
            .' x-on:click="expanded = ! expanded" x-bind:aria-expanded="expanded"'
            .' x-bind:aria-label="expanded ? '.e($labels).'.less : '.e($labels).'.all"'
            .' x-tooltip="{ content: expanded ? '.e($labels).'.less : '.e($labels).'.all, theme: $store.theme }">'
            .svg('lucide-maximize-2', 'size-menu-icon', ['x-show' => '! expanded'])->toHtml()
            .svg('lucide-minimize-2', 'size-menu-icon', ['x-show' => 'expanded'])->toHtml()
            .'</button>';
    }

    public function clampsInReadState(): bool
    {
        return in_array($this->customAttribute?->type, [CustomAttributeType::TEXT->value, CustomAttributeType::TEXTAREA->value, CustomAttributeType::RICH_EDITOR->value], true);
    }

    public static function inPlace(Field $field, Closure $save): Field
    {
        $field->hiddenLabel();

        if ($field instanceof Radio || $field instanceof ToggleButtons) {
            $field->inline();
        }

        if ($field instanceof ToggleButtons) {
            $field->size(Size::Small);
        }

        if ($field instanceof Textarea) {
            $field->rows(6);
        }

        if ($field instanceof Select && $field->isMultiple()) {
            $field = CheckboxList::make($field->getName())
                ->options($field->getOptions())
                ->allowHtml($field->isHtmlAllowed())
                ->hiddenLabel();
        }

        if ($field instanceof CheckboxList) {
            $field->searchable();
        }

        if ($field instanceof MultiValueInputComponent || $field instanceof PhoneInputComponent || $field instanceof RecordSelectInputComponent || $field instanceof RelationshipPickerComponent) {
            $field->inline();
        }

        if (! self::editsInPlace($field)) {
            return $field;
        }

        if ($field instanceof TextInput) {
            return $field->extraInputAttributes([
                'x-on:keydown.enter.prevent' => 'save()',
                'x-on:blur' => 'saveOnBlur($el)',
            ], merge: true);
        }

        return $field->live()->afterStateUpdated($save);
    }

    /**
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    public function component(Schema $schema, string $resource, ?Closure $configureField = null): Component
    {
        if ($this->customAttribute instanceof CustomAttribute) {
            return CustomAttributes::form()->only([$this->customAttribute->code])->build()->configureFieldsUsing($configureField);
        }

        $field = $this->nativeField($schema, $resource);

        return $configureField instanceof Closure ? $configureField($field) : $field;
    }

    public static function editsInPlace(Component $component): bool
    {
        return match (true) {
            $component instanceof Select, $component instanceof ToggleButtons => ! $component->isMultiple(),
            $component instanceof DateTimePicker => ! $component->hasTime(),
            $component instanceof TextInput, $component instanceof Radio, $component instanceof Toggle, $component instanceof Checkbox => true,
            default => false,
        };
    }

    /**
     * @return 'row'|'panel'|'popover'|'modal'
     */
    public static function surface(Component $component): string
    {
        return match (true) {
            $component instanceof RichEditor => 'modal',
            self::editsInPlace($component) => 'row',
            $component instanceof MultiValueInputComponent,
            $component instanceof PhoneInputComponent => $component->getAllowMultiple() ? 'popover' : 'panel',
            default => 'popover',
        };
    }

    public static function modalWidth(?Component $component): Width
    {
        return $component instanceof RichEditor ? Width::FiveExtraLarge : Width::Medium;
    }

    /**
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    private function nativeField(Schema $schema, string $resource): Field
    {
        return $resource::form(Schema::make($schema->getLivewire()))->getFlatFields(withHidden: true)[$this->column];
    }

    /**
     * @param  class-string<\Filament\Resources\Resource>  $resource
     */
    public function label(Schema $schema, string $resource): Htmlable|string
    {
        return $this->customAttribute instanceof CustomAttribute
            ? $this->customAttribute->name
            : $this->nativeField($schema, $resource)->getLabel() ?? '';
    }

    public function statePath(): string
    {
        return $this->customAttribute instanceof CustomAttribute
            ? self::CUSTOM_PREFIX.$this->customAttribute->code
            : (string) $this->column;
    }

    public function currentValue(Company|People|Opportunity $record): mixed
    {
        return $this->customAttribute instanceof CustomAttribute
            ? $record->getCustomAttributeValue($this->customAttribute)
            : $record->getOriginal((string) $this->column);
    }

    public function holds(Company|People|Opportunity $record, mixed $value): bool
    {
        $current = $this->currentValue($record);
        $value = $value === '' ? null : $value;

        if (is_scalar($current) && is_scalar($value)) {
            return (string) $current === (string) $value;
        }

        return $current === $value;
    }

    public function save(User $user, Company|People|Opportunity $record, mixed $value, ?CarbonImmutable $expectedUpdatedAt): Company|People|Opportunity
    {
        $value = $value === '' ? null : $value;

        $data = $this->customAttribute instanceof CustomAttribute
            ? ['custom_attributes' => [$this->customAttribute->code => $value]]
            : [(string) $this->column => $value];

        return self::update($user, $record, $data, $expectedUpdatedAt);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function update(User $user, Company|People|Opportunity $record, array $data, ?CarbonImmutable $expectedUpdatedAt = null): Company|People|Opportunity
    {
        $action = match ($record::class) {
            Company::class => UpdateCompany::class,
            People::class => UpdatePeople::class,
            Opportunity::class => UpdateOpportunity::class,
        };

        return resolve($action)->execute($user, $record, $data, $expectedUpdatedAt);
    }
}
