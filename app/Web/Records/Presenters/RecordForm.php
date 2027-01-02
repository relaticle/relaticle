<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\NoteField;
use App\Enums\CustomAttributes\TaskField;
use App\Enums\CustomAttributeType;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use App\Models\CustomAttributeRelationship;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\Media\RichContentAttachments;
use App\Web\Records\Enums\RecordPage;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Relaticle\CustomAttributes\Data\FieldTypeData;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Services\Phone\CountryPhoneService;
use Relaticle\CustomAttributes\Services\Relationships\CardinalityGuard;
use Relaticle\CustomAttributes\Services\Relationships\MissingRelationshipDefinitions;
use Relaticle\Enrichment\EnrichedEdit;

/**
 * @phpstan-type FormField array<string, mixed>
 */
final readonly class RecordForm
{
    public const string RELATIONS = 'relations';

    private const int MAX_LINKED_RECORDS = 100;

    public function __construct(
        private WorkspaceCustomAttributes $attributes,
        private RecordOptions $records,
        private CountryPhoneService $phones,
        private CardinalityGuard $cardinality,
        private MissingRelationshipDefinitions $missingDefinitions,
        private EnrichedEdit $enriched,
    ) {}

    /**
     * @return array{text: array<string, string>, fields: list<FormField>, values: array<string, mixed>, originals: array<string, string>, countries: list<array{code: string, label: string, calling: string}>}
     */
    public function open(RecordPage $records, CrmEntity $entity, Workspace $workspace, User $user, ?Model $record, string $zone): array
    {
        $links = $records->linkedTypes();
        $attributes = $this->shown($workspace, $entity);
        $builtIn = $this->builtInValues($entity, $links, $user, $record);
        $values = $attributes->mapWithKeys(fn (CustomAttribute $attribute): array => [$attribute->code => $this->value($attribute, $record, $workspace, $zone)])->all();
        $fields = $this->fields($entity, $links, $workspace, $user, $attributes, $record);
        $isReadOnly = $record instanceof Model && ($record->getAttribute('deleted_at') !== null || $user->cannot('update', $record));

        return [
            'text' => $this->text($entity, $record, $isReadOnly),
            'fields' => $isReadOnly ? array_map(static fn (array $field): array => [...$field, 'readOnly' => true, 'creates' => null], $fields) : $fields,
            'values' => [...$builtIn, 'custom_attributes' => (object) $values],
            'originals' => $record instanceof Company || $record instanceof People
                ? $this->enriched->originals($record, [...$builtIn, 'custom_attributes' => $values])
                : [],
            'countries' => $attributes->contains($this->takesPhones(...)) ? $this->countries() : [],
        ];
    }

    /**
     * One control of the form for a record that does not exist yet, holding a value as its attribute would store it.
     *
     * @return array{field: FormField, value: mixed, countries: list<array{code: string, label: string, calling: string}>}|null
     */
    public function control(CrmEntity $entity, Workspace $workspace, User $user, string $name, mixed $value): ?array
    {
        $attributes = $this->shown($workspace, $entity);
        $attribute = $attributes->first(static fn (CustomAttribute $attribute): bool => $attribute->getFieldName() === $name);
        $field = array_find($this->fields($entity, [], $workspace, $user, $attributes, null), static fn (array $field): bool => $field['name'] === $name);

        if ($field === null) {
            return null;
        }

        return [
            'field' => $field,
            'value' => $attribute instanceof CustomAttribute ? $this->shaped($attribute, $this->dated($attribute, $value), $workspace, $user->effectiveTimezone()) : $value,
            'countries' => $attribute instanceof CustomAttribute && $this->takesPhones($attribute) ? $this->countries() : [],
        ];
    }

    /**
     * What a member may edit where the record shows it: a built-in column or a custom attribute.
     */
    public function editable(RecordPage $records, Workspace $workspace, string $name): string|CustomAttribute|null
    {
        if (in_array($name, $records->editableColumns(), true)) {
            return $name;
        }

        return $this->shown($workspace, $records->entity())
            ->first(static fn (CustomAttribute $attribute): bool => $attribute->getFieldName() === $name && ! $attribute->settings->read_only);
    }

    /**
     * One control of the form, holding what the record holds.
     *
     * @return array{field: FormField, value: mixed, countries: list<array{code: string, label: string, calling: string}>}
     */
    public function editor(RecordPage $records, Company|People|Opportunity $record, string|CustomAttribute $field, Workspace $workspace, User $user): array
    {
        if ($field instanceof CustomAttribute) {
            return [
                'field' => $this->attributeFields(collect([$field]), $record)[0],
                'value' => $this->value($field, $record, $workspace, $user->effectiveTimezone()),
                'countries' => $this->takesPhones($field) ? $this->countries() : [],
            ];
        }

        $fields = $this->fields($records->entity(), $records->linkedTypes(), $workspace, $user, $this->attributes->forEntity($workspace, $records->entity()->value)->take(0), $record);

        return [
            'field' => array_find($fields, static fn (array $shown): bool => $shown['name'] === $field) ?? abort(404),
            'value' => $record->getAttribute($field),
            'countries' => [],
        ];
    }

    /**
     * The words every form shares.
     *
     * @return array<string, mixed>
     */
    public function interfaceStrings(): array
    {
        return [
            ...array_map(static fn (string $key): string => trans()->string($key), [
                'choose' => 'custom-attributes::custom-attributes.option.placeholder',
                'search' => 'custom-attributes::custom-attributes.option.search_placeholder',
                'search_records' => 'custom-attributes::custom-attributes.record.search_placeholder',
                'choose_record' => 'custom-attributes::custom-attributes.record.empty_state_label',
                'no_options' => 'filament-forms::components.select.no_options_message',
                'no_results' => 'filament-forms::components.select.no_search_results_message',
                'all_chosen' => 'custom-attributes::custom-attributes.record.all_chosen',
                'search_more' => 'custom-attributes::custom-attributes.record.search_more',
                'loading' => 'filament-forms::components.select.loading_message',
                'failed' => 'filament-forms::components.select.error_message',
                'clear' => 'custom-attributes::custom-attributes.values.clear_selection',
                'remove' => 'custom-attributes::custom-attributes.record.remove',
                'move_earlier' => 'custom-attributes::custom-attributes.record.move_up',
                'move_later' => 'custom-attributes::custom-attributes.record.move_down',
                'show_more' => 'filament-tables::table.columns.text.actions.expand_list',
                'add' => 'custom-attributes::custom-attributes.values.add',
                'delete' => 'custom-attributes::custom-attributes.values.delete',
                'new_tag' => 'filament-forms::components.tags_input.placeholder',
                'country' => 'custom-attributes::custom-attributes.phone.change_country',
                'search_country' => 'custom-attributes::custom-attributes.phone.search_country',
                'color' => 'filament-forms::components.color_picker.panel_label',
                'discard_title' => 'filament/panel.phone.discard_title',
                'discard_body' => 'filament/panel.phone.discard_body',
                'discard' => 'filament/panel.phone.discard',
                'discard_keep' => 'filament/panel.phone.discard_keep',
                'move_title' => 'custom-attributes::custom-attributes.record.steal_heading',
                'move' => 'custom-attributes::custom-attributes.record.steal_confirm',
                'move_cancel' => 'custom-attributes::custom-attributes.record.steal_cancel',
                'link_url' => 'filament-forms::components.rich_editor.actions.link.modal.form.url.label',
                'link_new_tab' => 'filament-forms::components.rich_editor.actions.link.modal.form.should_open_in_new_tab.label',
                'uploading' => 'filament-forms::components.rich_editor.uploading_file_message',
            ]),
            'writing' => trans()->get('filament/rich-editor'),
            'tools' => trans('filament-forms::components.rich_editor.tools'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function text(CrmEntity $entity, ?Model $record, bool $isReadOnly): array
    {
        if ($record instanceof Model) {
            return array_map(static fn (string $key): string => __($key, ['label' => $record->getAttribute($entity->titleColumn())]), $isReadOnly ? [
                'heading' => 'filament-actions::view.single.modal.heading',
            ] : [
                'heading' => 'filament-actions::edit.single.modal.heading',
                'submit' => 'filament-actions::edit.single.modal.actions.save.label',
                'saved' => 'filament-actions::edit.single.notifications.saved.title',
            ]);
        }

        return array_map(static fn (string $key): string => __($key, ['label' => $entity->label()]), [
            'heading' => 'filament-actions::create.single.modal.heading',
            'submit' => 'filament-actions::create.single.modal.actions.create.label',
            'submitAnother' => 'filament-actions::create.single.modal.actions.create_another.label',
            'saved' => 'filament-actions::create.single.notifications.created.title',
        ]);
    }

    /**
     * @return Collection<int, CustomAttribute>
     */
    public function shown(Workspace $workspace, CrmEntity $entity): Collection
    {
        return $this->attributes->forEntity($workspace, $entity->value)
            ->filter(function (CustomAttribute $attribute): bool {
                if (! $attribute->active || ! CustomAttributesType::getFieldType($attribute->type) instanceof FieldTypeData) {
                    return false;
                }

                if (! $this->isLink($attribute) || $attribute->relationshipDefinition() instanceof CustomAttributeRelationship) {
                    return true;
                }

                $this->missingDefinitions->report($attribute);

                return false;
            })
            ->values();
    }

    /**
     * @param  list<CrmEntity>  $links  the record types the form may link to
     * @param  Collection<int, CustomAttribute>  $attributes
     * @return list<FormField>
     */
    private function fields(CrmEntity $entity, array $links, Workspace $workspace, User $user, Collection $attributes, ?Model $record): array
    {
        $byCode = $attributes->toBase()->keyBy('code');
        $placed = match ($entity) {
            CrmEntity::Task => [
                $this->input('title', __('filament/resources/task.fields.title.label'), 255),
                ...$this->attributeFields(collect([TaskField::STATUS, TaskField::PRIORITY, TaskField::DUE_DATE])->map(static fn (TaskField $field): ?CustomAttribute => $byCode->get($field->value))->filter(), $record, span: 2),
                ['name' => 'assignee_ids', 'label' => __('filament/resources/task.fields.assignees.label'), 'type' => 'members', 'multiple' => true, 'span' => 2,
                    'placeholder' => __('filament/resources/task.fields.assignees.placeholder'), 'options' => $this->records->members($workspace, $user)],
                [...$this->relations($links, $record), 'span' => 4],
                ...$this->attributeFields($byCode->only([TaskField::DESCRIPTION->value]), $record),
            ],
            CrmEntity::Note => [
                $this->input('title', __('filament/resources/note.fields.title.label'), Note::TITLE_MAX_LENGTH),
                $this->relations($links, $record),
                ...$this->attributeFields($byCode->only([NoteField::BODY->value]), $record),
            ],
            CrmEntity::Company => [
                [...$this->input('name', __('filament/panel.tables.views.name'), 255), 'span' => 3],
                ['name' => 'account_owner_id', 'label' => __('filament/resources/company.fields.account_owner_id.label'), 'type' => 'members', 'span' => 3, 'options' => $this->records->members($workspace, $user)],
            ],
            CrmEntity::People => in_array(CrmEntity::Company, $links, true)
                ? [[...$this->input('name', __('filament/panel.tables.views.name'), 255), 'span' => 3], $this->linkedRecord('company_id', __('filament/resources/person.fields.company_id.label'), CrmEntity::Company, $record, $this->newCompany($user))]
                : [$this->input('name', __('filament/panel.tables.views.name'), 255)],
            CrmEntity::Opportunity => [
                [...$this->input('name', __('filament/panel.tables.views.name'), 255), 'placeholder' => __('filament/resources/opportunity.fields.name.placeholder')],
                ...in_array(CrmEntity::Company, $links, true) ? [$this->linkedRecord('company_id', __('filament/resources/opportunity.fields.company_id.label'), CrmEntity::Company, $record)] : [],
                ...in_array(CrmEntity::People, $links, true) ? [$this->linkedRecord('contact_id', __('filament/resources/opportunity.fields.contact_id.label'), CrmEntity::People, $record)] : [],
            ],
        };

        $rest = $byCode->except(array_map(static fn (array $field): string => str_replace('custom_attributes.', '', $field['name']), $placed));

        return [...$placed, ...$this->attributeFields($rest, $record)];
    }

    /**
     * @return FormField
     */
    private function input(string $name, string $label, int $maxLength): array
    {
        return ['name' => $name, 'label' => $label, 'type' => CustomAttributeType::TEXT->value, 'required' => true, 'maxLength' => $maxLength];
    }

    /**
     * @param  array{entity: string, label: string}|null  $creates  the record type the picker can make on the spot
     * @return FormField
     */
    private function linkedRecord(string $column, string $label, CrmEntity $type, ?Model $record, ?array $creates = null): array
    {
        return [
            'name' => $column,
            'label' => $label,
            'type' => 'records',
            'span' => 3,
            'targets' => [$type->value],
            'options' => $this->records->found($type, $this->filled($record?->getAttribute($column))),
            'creates' => $creates,
        ];
    }

    /**
     * @return array{entity: string, label: string}|null
     */
    private function newCompany(User $user): ?array
    {
        return $user->can('create', Company::class)
            ? ['entity' => CrmEntity::Company->value, 'label' => __('filament/resources/person.pages.list.actions.create_company.label')]
            : null;
    }

    /**
     * @param  list<CrmEntity>  $types
     * @return FormField
     */
    private function relations(array $types, ?Model $record): array
    {
        return [
            'name' => self::RELATIONS,
            'label' => __('filament/components/linked-records.label'),
            'type' => 'records',
            'multiple' => true,
            'placeholder' => __('filament/components/linked-records.placeholder'),
            'targets' => array_column($types, 'value'),
            'options' => $record instanceof Task || $record instanceof Note ? $this->records->linked($record, $types) : [],
        ];
    }

    /**
     * @param  Collection<array-key, CustomAttribute>  $attributes
     * @return list<FormField>
     */
    private function attributeFields(Collection $attributes, ?Model $record, int $span = 6): array
    {
        return array_values($attributes->map(fn (CustomAttribute $attribute): array => [
            'name' => $attribute->getFieldName(),
            'label' => $attribute->name,
            'type' => $attribute->type,
            'span' => $span,
            'readOnly' => $attribute->settings->read_only,
            ...$this->settings($attribute, $record),
        ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(CustomAttribute $attribute, ?Model $record): array
    {
        return match (CustomAttributeType::from($attribute->type)) {
            CustomAttributeType::TEXT => ['maxLength' => 255],
            CustomAttributeType::TEXTAREA => ['maxLength' => 50000],
            CustomAttributeType::CURRENCY => ['prefix' => $attribute->currencyPrefix(), 'decimals' => $attribute->getDecimalPlaces()],
            CustomAttributeType::EMAIL => ['max' => $attribute->maxValues() ?? 1, 'placeholder' => __('custom-attributes::custom-attributes.email.add_email_placeholder')],
            CustomAttributeType::PHONE => ['max' => $attribute->maxValues() ?? 1, 'placeholder' => __('custom-attributes::custom-attributes.phone.add_phone_placeholder')],
            CustomAttributeType::LINK,
            CustomAttributeType::DOMAIN => ['max' => $attribute->maxValues() ?? 1, 'placeholder' => __('custom-attributes::custom-attributes.link.add_link_placeholder')],
            CustomAttributeType::SELECT,
            CustomAttributeType::STATUS,
            CustomAttributeType::RADIO,
            CustomAttributeType::TOGGLE_BUTTONS,
            CustomAttributeType::MULTI_SELECT,
            CustomAttributeType::CHECKBOX_LIST,
            CustomAttributeType::TAGS_INPUT => ['options' => $this->choices($attribute)],
            CustomAttributeType::RICH_EDITOR => ['checklists' => $attribute->holdsChecklists(), 'document' => $attribute->isDocument()],
            CustomAttributeType::RECORD,
            CustomAttributeType::RELATIONSHIP => $this->links($attribute, $record),
            default => [],
        };
    }

    /**
     * @return list<array{id: string, label: string, color: ?string}>
     */
    private function choices(CustomAttribute $attribute): array
    {
        return array_values($attribute->options->map(static fn (CustomAttributeOption $option): array => [
            'id' => (string) $option->getKey(),
            'label' => (string) $option->name,
            'color' => $attribute->settings->enable_option_colors ? $option->settings->color : null,
        ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function links(CustomAttribute $attribute, ?Model $record): array
    {
        $target = CrmEntity::from((string) $attribute->targetEntityType());

        return [
            'multiple' => $attribute->allowsMultipleRecords(),
            'max' => $attribute->allowsMultipleRecords() ? self::MAX_LINKED_RECORDS : 1,
            'targets' => [$target->value],
            'options' => $record instanceof Model ? $this->records->linkedBy($attribute, $record, $target, $this->recordIds($attribute, $record)) : [],
            'asksBeforeMoving' => $attribute->type === CustomAttributeType::RELATIONSHIP->value && $this->cardinality->canTakeFromHolder($attribute) ? $attribute->getKey() : null,
        ];
    }

    /**
     * @param  list<CrmEntity>  $links
     * @return array<string, mixed>
     */
    private function builtInValues(CrmEntity $entity, array $links, User $user, ?Model $record): array
    {
        return match (true) {
            $record instanceof Company => ['name' => $record->name, 'account_owner_id' => $record->account_owner_id],
            $record instanceof Task => ['title' => $record->title, 'assignee_ids' => $record->assignees()->pluck('users.id')->all(), self::RELATIONS => array_column($this->records->linked($record, $links), 'id')],
            $record instanceof Note => ['title' => $record->title, self::RELATIONS => array_column($this->records->linked($record, $links), 'id')],
            $entity === CrmEntity::People && in_array(CrmEntity::Company, $links, true) => ['name' => $record?->getAttribute('name') ?? '', 'company_id' => $record?->getAttribute('company_id')],
            $entity === CrmEntity::Opportunity => ['name' => $record?->getAttribute('name') ?? '', 'company_id' => $record?->getAttribute('company_id'), 'contact_id' => $record?->getAttribute('contact_id')],
            $record instanceof Model => ['name' => $record->getAttribute('name')],
            $entity === CrmEntity::Company => ['name' => '', 'account_owner_id' => $user->getKey()],
            $entity === CrmEntity::Task => ['title' => '', 'assignee_ids' => [], self::RELATIONS => []],
            $entity === CrmEntity::Note => ['title' => '', self::RELATIONS => []],
            default => ['name' => ''],
        };
    }

    private function value(CustomAttribute $attribute, ?Model $record, Workspace $workspace, string $zone): mixed
    {
        return $this->shaped($attribute, $this->stored($attribute, $record), $workspace, $zone);
    }

    private function stored(CustomAttribute $attribute, ?Model $record): mixed
    {
        return $record instanceof Model && method_exists($record, 'getCustomAttributeValue') ? $record->getCustomAttributeValue($attribute) : null;
    }

    private function dated(CustomAttribute $attribute, mixed $value): mixed
    {
        return is_string($value) && filled($value) && in_array($attribute->type, [CustomAttributeType::DATE->value, CustomAttributeType::DATE_TIME->value], true)
            ? Date::parse($value)
            : $value;
    }

    private function shaped(CustomAttribute $attribute, mixed $value, Workspace $workspace, string $zone): mixed
    {
        return match (CustomAttributeType::from($attribute->type)) {
            CustomAttributeType::CHECKBOX,
            CustomAttributeType::TOGGLE => (bool) $value,
            CustomAttributeType::DATE => $value instanceof CarbonInterface ? $value->format('Y-m-d') : null,
            CustomAttributeType::DATE_TIME => $value instanceof CarbonInterface ? $value->setTimezone($zone)->format('Y-m-d\TH:i') : null,
            CustomAttributeType::RICH_EDITOR => is_string($value) && filled($value) ? RichContentAttachments::forWorkspace((string) $workspace->getKey())->rewriteAttachmentUrls($value) : null,
            CustomAttributeType::PHONE => $this->phoneNumbers($value),
            CustomAttributeType::RECORD,
            CustomAttributeType::RELATIONSHIP,
            CustomAttributeType::EMAIL,
            CustomAttributeType::LINK,
            CustomAttributeType::DOMAIN,
            CustomAttributeType::MULTI_SELECT,
            CustomAttributeType::CHECKBOX_LIST,
            CustomAttributeType::TAGS_INPUT => $this->filled($value),
            default => $value,
        };
    }

    /**
     * @return list<string>
     */
    private function recordIds(CustomAttribute $attribute, Model $record): array
    {
        return $this->filled($this->stored($attribute, $record));
    }

    /**
     * @return list<array{country: string, number: string}>
     */
    private function phoneNumbers(mixed $value): array
    {
        $country = $this->phones->detectCountryFromLocale();

        return array_map(fn (string $number): array => $this->phones->parseE164($number, $country), $this->filled($value));
    }

    /**
     * @return list<string>
     */
    private function filled(mixed $value): array
    {
        return array_values(array_filter($value instanceof Collection ? $value->all() : Arr::wrap($value), static fn (mixed $item): bool => is_string($item) && $item !== ''));
    }

    /**
     * @return list<array{code: string, label: string, calling: string}>
     */
    private function countries(): array
    {
        $names = $this->phones->getCountryOptionsWithNames();

        return array_map(fn (string $code): array => ['code' => $code, 'label' => $names[$code], 'calling' => "+{$this->phones->getCallingCode($code)}"], array_keys($names));
    }

    private function takesPhones(CustomAttribute $attribute): bool
    {
        return $attribute->type === CustomAttributeType::PHONE->value;
    }

    private function isLink(CustomAttribute $attribute): bool
    {
        return in_array($attribute->type, [CustomAttributeType::RECORD->value, CustomAttributeType::RELATIONSHIP->value], true);
    }
}
