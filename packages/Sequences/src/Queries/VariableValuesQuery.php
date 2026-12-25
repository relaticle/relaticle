<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Enums\CustomAttributeType;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Locales;
use App\Support\PlainText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\CustomAttributeValue;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\Variable;
use Relaticle\Sequences\Data\VariableContext;
use Relaticle\Sequences\Execution\Models\RunEvent;

final readonly class VariableValuesQuery
{
    private const array ENTITIES = ['people' => 'recipient', 'company' => 'company', 'opportunity' => 'opportunity'];

    public const array BUILT_IN = [
        'recipient.first_name', 'recipient.name', 'recipient.email', 'record.name', 'company.name', 'opportunity.name',
        'sender.first_name', 'sender.name', 'sender.email', 'assignee.first_name', 'assignee.name', 'workspace.name',
        'date.today', 'date.planned',
    ];

    /** @var list<string> */
    private const array STEP_RESULTS = [
        'sent', 'completed', 'skipped', 'expired',
        'message_sent', 'marked_sent', 'note_added', 'record_changed', 'record_unchanged',
    ];

    private const array PROTECTED_TYPES = [
        FieldDataType::NUMERIC, FieldDataType::FLOAT, FieldDataType::DATE, FieldDataType::DATE_TIME,
        FieldDataType::BOOLEAN, FieldDataType::SINGLE_CHOICE, FieldDataType::MULTI_CHOICE,
    ];

    private const array CONTACT_TYPES = [
        CustomAttributeType::EMAIL->value, CustomAttributeType::PHONE->value, CustomAttributeType::LINK->value, CustomAttributeType::DOMAIN->value,
    ];

    /** @var list<string> */
    private const array WITHHELD_TYPES = [
        CustomAttributeType::EMAIL->value, CustomAttributeType::PHONE->value, CustomAttributeType::RICH_EDITOR->value, CustomAttributeType::COLOR_PICKER->value,
    ];

    private const int MAX_FACT_LENGTH = 500;

    /**
     * @param  list<Step>  $steps
     * @param  array<string, CustomAttribute>|null  $fields
     * @return array<string, Variable>
     */
    public function catalog(Workspace $workspace, array $steps = [], ?array $fields = null): array
    {
        $variables = [];
        foreach (self::BUILT_IN as $path) {
            $variables[$path] = new Variable($path, __('sequences::variables.'.$path), fallback: ! str_starts_with($path, 'sender.') && $path !== 'recipient.email');
        }
        foreach ($fields ?? $this->fields($workspace) as $path => $field) {
            $type = CustomAttributesType::getFieldType($field->type);
            $protected = in_array($type?->dataType, self::PROTECTED_TYPES, true) && ! in_array($field->type, self::CONTACT_TYPES, true);
            $variables[$path] = new Variable($path, $field->name, $protected, (string) $field->id, $type?->label, $field->type !== CustomAttributeType::EMAIL->value);
        }
        foreach ($steps as $index => $step) {
            foreach ($step->prompts as $prompt) {
                $variables["ai.{$prompt['id']}"] = new Variable("ai.{$prompt['id']}", $prompt['instruction'], fallback: false);
            }
            foreach (['result', 'date'] as $part) {
                $path = "step.$step->id.$part";
                $variables[$path] = new Variable($path, __('sequences::variables.step.'.$part, ['number' => $index + 1]), detail: $step->title);
            }
        }

        return $this->distinguished($variables);
    }

    /**
     * @param  list<Step>  $steps
     * @param  array<string, CustomAttribute>|null  $fields  the fields of the workspace, read once for many records
     * @return array<string, array<string, array{value: mixed, text: ?string, state: string, field: ?string, number: ?int, protected: bool, fallback: bool}>>
     */
    public function values(User $viewer, VariableContext $context, array $steps, ?string $only = null, ?array $fields = null): array
    {
        $used = array_filter(array_map(Variable::paths(...), array_column($steps, null, 'id')));
        if ($only !== null ? ! isset($used[$only]) : $used === []) {
            return [];
        }
        $locale = $context->owner?->effectiveLocale() ?? (string) config('app.default_locale');

        return Locales::within($locale, fn (): array => $this->resolved($viewer, $context, $steps, $used, $only, $fields ?? $this->fields($viewer->currentWorkspace)));
    }

    /**
     * @param  list<Step>  $steps
     * @param  array<string, list<string>>  $used
     * @param  array<string, CustomAttribute>  $fields
     * @return array<string, array<string, array{value: mixed, text: ?string, state: string, field: ?string, number: ?int, protected: bool, fallback: bool}>>
     */
    private function resolved(User $viewer, VariableContext $context, array $steps, array $used, ?string $only, array $fields): array
    {
        $workspace = $viewer->currentWorkspace;
        $catalog = $this->catalog($workspace, $steps, $fields);
        $records = $this->records($viewer, $context);
        $ids = array_column($steps, 'id');
        $shared = $resolved = [];

        foreach ($steps as $index => $step) {
            if ($only !== null && $step->id !== $only) {
                continue;
            }
            $pins = array_column($step->variables, 'id', 'path');
            $instructions = array_column($step->prompts, 'instruction', 'id');
            foreach ($used[$step->id] ?? [] as $path) {
                $prompt = str_starts_with($path, 'ai.') ? substr($path, 3) : null;
                if ($prompt !== null && isset($instructions[$prompt])) {
                    $text = $context->texts[$prompt] ?? null;
                    $resolved[$step->id][$path] = ['value' => $text, 'text' => $text, 'state' => $text === null ? 'unwritten' : 'ok',
                        'field' => $instructions[$prompt], 'number' => null, 'protected' => false, 'fallback' => false];

                    continue;
                }
                $variable = $catalog[$path] ?? null;
                $position = str_starts_with($path, 'step.') ? array_search(explode('.', $path)[1], $ids, true) : null;
                $isEarlier = $position === null || ($position !== false && $position < $index);
                if (! $variable instanceof Variable || ! $isEarlier || ($variable->attributeId !== null && ($pins[$path] ?? $variable->attributeId) !== $variable->attributeId)) {
                    $resolved[$step->id][$path] = ['value' => null, 'text' => null, 'state' => 'removed',
                        'field' => $this->lostName($workspace, $pins[$path] ?? null), 'number' => null, 'protected' => false, 'fallback' => true];

                    continue;
                }
                $value = in_array($variable->scope(), ['assignee', 'date', 'step'], true)
                    ? $this->stepValue($workspace, $context, $step, $path)
                    : $shared[$path] ??= $this->recordValue($workspace, $context, $records, $fields[$path] ?? null, $path);
                $resolved[$step->id][$path] = [...$value, 'field' => $variable->attributeId === null ? null : $variable->label,
                    'number' => is_int($position) ? $position + 1 : null, 'protected' => $variable->protected, 'fallback' => $variable->fallback];
            }
        }

        return $resolved;
    }

    /**
     * @param  array<string, Variable>  $variables
     * @return array<string, Variable>
     */
    private function distinguished(array $variables): array
    {
        $counts = array_count_values(array_map(static fn (Variable $variable): string => $variable->scope().':'.$variable->label, $variables));

        return array_map(static fn (Variable $variable): Variable => $counts[$variable->scope().':'.$variable->label] > 1 && $variable->attributeId !== null
            ? $variable->withDetail($variable->detail.' · '.Str::after($variable->path, '.'))
            : $variable, $variables);
    }

    /** @return array<string, CustomAttribute> */
    public function fields(Workspace $workspace): array
    {
        $fields = [];
        $rows = CustomAttribute::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $workspace->id)
            ->whereIn('entity_type', array_keys(self::ENTITIES))->active()->with('options')->orderBy('sort_order')->orderBy('id')->get();
        foreach ($rows as $field) {
            $path = self::ENTITIES[$field->entity_type].'.'.$field->code;
            $type = CustomAttributesType::getFieldType($field->type);
            if (! $type || $type->dataType === FieldDataType::FILE || $field->requiresRelationship() || $field->settings->encrypted || in_array($path, self::BUILT_IN, true)) {
                continue;
            }
            $fields[$path] = $field;
        }

        return $fields;
    }

    // What a model may read of the records: never an address, and no rich text, because that can hold pasted mail.
    /** @return array<string, string> */
    public function facts(User $viewer, VariableContext $context): array
    {
        $workspace = $viewer->currentWorkspace;
        $records = $this->records($viewer, $context);
        $fields = array_filter($this->fields($workspace), static fn (CustomAttribute $field): bool => ! in_array($field->type, self::WITHHELD_TYPES, true));
        $facts = [];
        foreach (['recipient.name', 'company.name', 'opportunity.name', ...array_keys($fields)] as $path) {
            $text = $this->recordValue($workspace, $context, $records, $fields[$path] ?? null, $path)['text'];
            if ($text !== null) {
                $facts[Variable::describe($path, isset($fields[$path]) ? $fields[$path]->name : null)] = Str::limit(Str::squish($text), self::MAX_FACT_LENGTH);
            }
        }

        return $facts;
    }

    /** @return array<string, Model|null> */
    private function records(User $viewer, VariableContext $context): array
    {
        $target = $context->target;
        $company = $target instanceof Company ? $target : $target?->loadMissing('company')->company;
        $records = [
            'record' => $target,
            'recipient' => $context->recipient,
            'company' => $company && $viewer->can('view', $company) ? $company : null,
            'opportunity' => $target instanceof Opportunity ? $target : null,
        ];
        foreach (array_filter($records) as $record) {
            $record->loadMissing('customAttributeValues');
        }

        return [...$records, 'hidden' => $company && ! $records['company'] ? $company : null];
    }

    /**
     * @param  array<string, Model|null>  $records
     * @return array{value: mixed, text: ?string, state: string}
     */
    private function recordValue(Workspace $workspace, VariableContext $context, array $records, ?CustomAttribute $field, string $path): array
    {
        [$scope, $key] = explode('.', $path, 2);
        $text = match ($path) {
            'recipient.email' => $context->address,
            'sender.name' => $context->owner?->name,
            'sender.first_name' => $this->firstName($context->owner?->name),
            'sender.email' => $context->owner?->email,
            'workspace.name' => $workspace->name,
            default => null,
        };
        if (in_array($scope, ['sender', 'workspace'], true) || $path === 'recipient.email') {
            return $this->plain($text);
        }

        $record = $records[$scope] ?? null;
        if (! $record instanceof Model) {
            return ['value' => null, 'text' => null, 'state' => $scope === 'company' && $records['hidden'] ? 'inaccessible' : 'missing'];
        }
        if ($field instanceof CustomAttribute) {
            return $this->typed($field, $record, $context->zone);
        }
        $name = $record instanceof Opportunity || $record instanceof Company || $record instanceof People ? (string) $record->name : null;

        return $this->plain($key === 'first_name' ? $this->firstName($name) : $name);
    }

    /** @return array{value: mixed, text: ?string, state: string} */
    private function stepValue(Workspace $workspace, VariableContext $context, Step $step, string $path): array
    {
        [$scope, $key, $part] = [...explode('.', $path), null];
        if ($scope === 'date') {
            $date = $key === 'today' ? now() : ($context->dates[$step->id] ?? null);

            return $this->plain($date?->setTimezone($context->zone)->isoFormat('ll'));
        }
        if ($scope === 'assignee') {
            $name = User::query()->memberOf($workspace)->whereKey($context->assignees[$step->id] ?? $step->assigneeId ?? $context->owner?->id)->value('name');

            return $this->plain($key === 'first_name' ? $this->firstName($name) : $name);
        }
        $event = $context->events?->first(static fn (RunEvent $event): bool => $event->step_id === $key
            && in_array($event->reason, self::STEP_RESULTS, true));
        if (! $event instanceof RunEvent && (! $context->events instanceof Collection || in_array($key, $context->open, true))) {
            return ['value' => null, 'text' => null, 'state' => 'future'];
        }

        return $this->plain(match (true) {
            ! $event instanceof RunEvent => null,
            $part === 'date' => Date::parse($event->occurred_at)->setTimezone($context->zone)->isoFormat('ll'),
            default => (string) __('sequences::progress.'.$event->reason),
        });
    }

    /** @return array{value: mixed, text: ?string, state: string} */
    private function typed(CustomAttribute $field, Model $record, string $zone): array
    {
        $raw = $record->getRelation('customAttributeValues')->firstWhere('custom_attribute_id', $field->id)
            ?->getAttribute(CustomAttributeValue::getValueColumn($field->type));

        return $this->described($field, $raw, $zone);
    }

    /** @return array{value: mixed, text: ?string, state: string} */
    public function described(CustomAttribute $field, mixed $raw, string $zone): array
    {
        $raw = $raw instanceof Collection ? $raw->all() : $raw;
        if (in_array($raw, [null, '', []], true)) {
            return ['value' => null, 'text' => null, 'state' => 'missing'];
        }

        $options = $field->options->pluck('name', 'id');
        $names = static fn (mixed $ids): array => array_map(static fn (mixed $id): string => $options->get((string) $id) ?? (string) $id, array_values((array) $ids));
        [$value, $text] = match (CustomAttributesType::getFieldType($field->type)?->dataType) {
            FieldDataType::BOOLEAN => [(bool) $raw, $raw ? __('Yes') : __('No')],
            FieldDataType::SINGLE_CHOICE => [(string) $raw, $names($raw)[0]],
            FieldDataType::MULTI_CHOICE => [array_map(strval(...), array_values((array) $raw)), implode(', ', $names($raw))],
            FieldDataType::DATE => [Date::parse($raw)->toDateString(), Date::parse($raw)->isoFormat('ll')],
            FieldDataType::DATE_TIME => [Date::parse($raw)->utc()->toIso8601String(), Date::parse($raw)->setTimezone($zone)->isoFormat('lll')],
            FieldDataType::NUMERIC, FieldDataType::FLOAT => [(float) $raw, $this->number($field, (float) $raw)],
            default => [$raw, is_array($raw) ? implode(', ', array_map(strval(...), $raw)) : (string) $raw],
        };
        if ($field->type === CustomAttributeType::RICH_EDITOR->value) {
            $text = PlainText::paragraphsFromHtml((string) $raw);
        }

        return ['value' => $value, 'text' => $text, 'state' => 'ok'];
    }

    private function number(CustomAttribute $field, float $amount): string
    {
        if ($field->type !== CustomAttributeType::CURRENCY->value) {
            return rtrim(rtrim(number_format($amount, 4, '.', ''), '0'), '.');
        }
        $code = $field->getCurrencyCode();
        $text = $field->getCurrencyDisplayType() === 'code'
            ? Number::format($amount, $field->getDecimalPlaces())
            : Number::currency($amount, $code, precision: $field->getDecimalPlaces());

        return match (true) {
            $text === false => "$code $amount",
            $field->getCurrencyDisplayType() === 'code' => "$code $text",
            default => $text,
        };
    }

    /** @return array{value: mixed, text: ?string, state: string} */
    private function plain(?string $text): array
    {
        $text = filled($text) ? trim($text) : null;

        return ['value' => $text, 'text' => $text, 'state' => $text === null ? 'missing' : 'ok'];
    }

    private function firstName(?string $name): ?string
    {
        return filled($name) ? Str::before(trim($name), ' ') : null;
    }

    private function lostName(Workspace $workspace, ?string $attributeId): ?string
    {
        $name = $attributeId === null ? null : CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $workspace->id)->whereKey($attributeId)->value('name');

        return is_string($name) ? $name : null;
    }
}
