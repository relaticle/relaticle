<?php

declare(strict_types=1);

namespace App\Filament\Components\Infolists;

use App\Actions\Company\UpdateCompany;
use App\Actions\Opportunity\UpdateOpportunity;
use App\Actions\People\UpdatePeople;
use App\Data\SeenValue;
use App\Enums\CustomAttributeType;
use App\Filament\Components\Tables\ColumnHeaderLabel;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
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
use Filament\Resources\Resource as FilamentResource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Facades\CustomAttributes;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\MultiValueInput\MultiValueInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\PhoneInput\PhoneInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RecordSelectInput\RecordSelectInputComponent;
use Relaticle\CustomAttributes\Filament\Integration\Components\Forms\RelationshipPicker\RelationshipPickerComponent;

final readonly class EditableField
{
    public const string ACTION = 'editField';

    private const string CUSTOM_PREFIX = 'custom_attributes.';

    public function __construct(
        public string $key,
        public ?string $column,
        public ?CustomAttribute $customAttribute,
    ) {}

    /**
     * @param  array<int, string>  $nativeKeys
     */
    public static function resolve(Company|People|Opportunity $record, string $key, array $nativeKeys): ?self
    {
        if (in_array($key, $nativeKeys, true)) {
            $relation = $record->{Str::before($key, '.')}();

            return $relation instanceof BelongsTo ? new self($key, $relation->getForeignKeyName(), null) : null;
        }

        $customAttribute = self::customAttribute($record, $key);

        return ! $customAttribute instanceof CustomAttribute || $customAttribute->settings->read_only ? null : new self($key, null, $customAttribute);
    }

    private static function customAttribute(Company|People|Opportunity $record, string $key): ?CustomAttribute
    {
        if (! str_starts_with($key, self::CUSTOM_PREFIX)) {
            return null;
        }

        $code = substr($key, strlen(self::CUSTOM_PREFIX));

        return resolve(WorkspaceCustomAttributes::class)
            ->forEntity((string) $record->workspace_id, $record->getMorphClass())
            ->first(fn (CustomAttribute $field): bool => $field->active && $field->code === $code);
    }

    public static function canEdit(Company|People|Opportunity $record): bool
    {
        return ! $record->trashed() && Gate::allows('update', $record);
    }

    public static function lockedReason(Company|People|Opportunity $record): ?string
    {
        if ($record->trashed()) {
            return __('filament/record-page.inline_edit.deleted');
        }

        $response = Gate::inspect('update', $record);

        return $response->allowed() ? null : $response->message();
    }

    /**
     * @param  array<int, string>  $nativeKeys
     */
    public static function decorate(Entry $entry, Company|People|Opportunity $record, array $nativeKeys): Entry
    {
        $key = $entry->getName();
        $field = self::resolve($record, $key, $nativeKeys);

        if (! $field instanceof self) {
            return self::customAttribute($record, $key)?->settings->read_only === true ? $entry->afterContent(new HtmlString(self::lock())) : $entry;
        }

        $pencil = svg('lucide-pencil', 'fi-editable-pencil size-menu-icon')->toHtml().svg('lucide-check', 'fi-editable-saved size-menu-icon')->toHtml();

        if ($entry instanceof TextEntry && $field->clampsInReadState()) {
            $entry->lineClamp(1);
            $pencil = '<span class="fi-editable-actions">'.self::expandButton().$pencil.'</span>';
        }
        $attributes = ['data-editable-field' => $key];

        if ($entry instanceof RecordChipEntry) {
            $attributes['class'] = 'fi-editable-linked';
        }

        return $entry
            ->placeholder(fn (Entry $component): Htmlable => new HtmlString(
                '<span class="sm:hidden">'.e(__('filament/record-page.empty')).'</span>'
                .svg('lucide-plus', 'fi-editable-add-icon max-sm:hidden')->toHtml().'<span class="truncate max-sm:hidden">'.e(__('filament/record-page.inline_edit.add', ['field' => ColumnHeaderLabel::text($component->getLabel())])).'</span>',
            ))
            ->afterContent(new HtmlString($pencil))
            ->entryWrapperView('filament.app.inline-edit-entry')
            ->extraEntryWrapperAttributes($attributes, merge: true);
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
        $type = CustomAttributeType::tryFrom((string) $this->customAttribute?->type);

        return $type === CustomAttributeType::TEXT || $type?->isFreeText() === true;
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
     * @param  class-string<FilamentResource>  $resource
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
     * @param  class-string<FilamentResource>  $resource
     */
    private function nativeField(Schema $schema, string $resource): Field
    {
        return $resource::form(Schema::make($schema->getLivewire()))->getFlatFields(withHidden: true)[$this->column];
    }

    /**
     * @param  class-string<FilamentResource>  $resource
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

    public function seen(Company|People|Opportunity $record): string
    {
        return SeenValue::of($record, $this->customAttribute ?? (string) $this->column)->fingerprint;
    }

    public function save(User $user, Company|People|Opportunity $record, mixed $value, string $seen): Company|People|Opportunity
    {
        $data = $this->customAttribute instanceof CustomAttribute
            ? ['custom_attributes' => [$this->customAttribute->code => $value]]
            : [(string) $this->column => $value];

        return self::update($user, $record, $data, new SeenValue($this->customAttribute ?? (string) $this->column, $seen));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function update(User $user, Company|People|Opportunity $record, array $data, ?SeenValue $seen = null): Company|People|Opportunity
    {
        $action = match ($record::class) {
            Company::class => UpdateCompany::class,
            People::class => UpdatePeople::class,
            Opportunity::class => UpdateOpportunity::class,
        };

        return resolve($action)->execute($user, $record, $data, $seen);
    }
}
