<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

use App\Data\ListQuery;
use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use App\Queries\FilterTree;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;
use Relaticle\CustomAttributes\Models\Scopes\TenantScope;
use Spatie\LaravelData\Data;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class Trigger extends Data
{
    public const string CREATED = 'created';

    public const string CHANGED = 'changed';

    public const string OFF = 'off';

    public const string REVIEW = 'review';

    public const string AUTOMATIC = 'automatic';

    /** @var list<CreationSource> */
    public const array ALWAYS = [CreationSource::WEB, CreationSource::API, CreationSource::MCP, CreationSource::CHAT];

    /** @param  array<string, mixed>|null  $filter */
    public function __construct(
        public readonly string $entity,
        public readonly string $event,
        public readonly ?string $field = null,
        public readonly ?string $value = null,
        public readonly ?array $filter = null,
        public readonly bool $imports = false,
        public readonly bool $mailbox = false,
    ) {}

    public static function checked(mixed $input, Workspace $workspace, ?User $author = null): ?self
    {
        if (in_array($input, [null, []], true)) {
            return null;
        }
        $checked = Validator::make(['trigger' => $input], [
            'trigger' => ['array:entity,event,field,value,filter,imports,mailbox'],
            'trigger.entity' => ['required', Rule::in(Step::ENTITIES)],
            'trigger.event' => ['required', Rule::in([self::CREATED, self::CHANGED])],
            'trigger.field' => ['nullable', 'string', 'max:255', 'required_if:trigger.event,'.self::CHANGED, 'prohibited_if:trigger.event,'.self::CREATED],
            'trigger.value' => ['nullable', 'string', 'max:255', 'required_if:trigger.event,'.self::CHANGED, 'prohibited_if:trigger.event,'.self::CREATED],
            'trigger.filter' => ['nullable', 'array'],
            'trigger.imports' => ['boolean'],
            'trigger.mailbox' => ['boolean'],
        ]);
        if ($checked->fails()) {
            $unfinished = $checked->errors()->keys() === ['trigger.value'] && $input['event'] === self::CHANGED;
            throw ValidationException::withMessages(['trigger' => __($unfinished ? 'sequences::trigger.needs_value' : 'sequences::trigger.invalid')]);
        }
        $data = $checked->validated()['trigger'];
        $trigger = new self($data['entity'], $data['event'], $data['field'] ?? null, $data['value'] ?? null,
            FilterTree::trimmed($input['filter'] ?? null) ?: null, (bool) ($data['imports'] ?? false), (bool) ($data['mailbox'] ?? false));
        if ($trigger->event === self::CHANGED && ! array_key_exists((string) $trigger->value, self::choices($workspace->id, $trigger->entity)[$trigger->field]['options'] ?? [])) {
            throw ValidationException::withMessages(['trigger' => __('sequences::trigger.invalid_value')]);
        }
        $trigger->checkFilter($author?->setRelation('currentWorkspace', $workspace));

        return $trigger;
    }

    /** @return array<string, array{label: string, options: array<string, string>}> */
    public static function choices(string $workspaceId, string $entity): array
    {
        return CustomAttribute::query()->withoutGlobalScope(TenantScope::class)->where('tenant_id', $workspaceId)
            ->where('entity_type', $entity)->active()->with('options')->orderBy('sort_order')->orderBy('id')->get()
            ->filter(static fn (CustomAttribute $field): bool => CustomAttributesType::getFieldType($field->type)?->dataType === FieldDataType::SINGLE_CHOICE
                && ! $field->settings->encrypted && $field->options->isNotEmpty())
            ->mapWithKeys(static fn (CustomAttribute $field): array => [$field->code => [
                'label' => $field->name, 'options' => $field->options->sortBy('sort_order')->pluck('name', 'id')->all(),
            ]])->all();
    }

    // Read as the given person: the list query authorizes and bounds the workspace itself.
    public function passes(User $viewer, string $recordId): bool
    {
        $held = $this->event === self::CHANGED ? ['custom_attributes' => [$this->field => ['$eq' => $this->value]]] : null;
        $filter = $held !== null && $this->filter !== null ? ['$and' => [$this->filter, $held]] : $held ?? $this->filter;

        return resolve(CrmEntity::from($this->entity)->query())->for($viewer, new ListQuery(filter: $filter))->whereKey($recordId)->exists();
    }

    public function allows(CreationSource $source): bool
    {
        return match ($source) {
            CreationSource::IMPORT => $this->imports,
            CreationSource::MAILBOX => $this->mailbox,
            default => in_array($source, self::ALWAYS, true),
        };
    }

    /** @param  array<string, mixed>  $event */
    public function matches(array $event): bool
    {
        if (($event['entity'] ?? null) !== $this->entity || ($event['event'] ?? null) !== $this->event) {
            return false;
        }

        return $this->event === self::CREATED || (($event['field'] ?? null) === $this->field
            && (string) ($event['to'] ?? '') === $this->value && (string) ($event['from'] ?? '') !== $this->value);
    }

    public function summary(string $workspaceId): string
    {
        $choice = $this->field === null ? null : self::choices($workspaceId, $this->entity)[$this->field] ?? null;
        $names = ['field' => $choice['label'] ?? $this->field, 'value' => $choice['options'][$this->value] ?? $this->value];

        return implode(' · ', array_filter([
            __("sequences::trigger.summary_{$this->event}.{$this->entity}", $names),
            $this->filter === null ? null : __('sequences::trigger.filter'),
            $this->imports ? __('sequences::trigger.imports') : null,
            $this->mailbox ? __('sequences::trigger.mailbox') : null,
        ]));
    }

    public function digest(): string
    {
        return hash('sha256', json_encode(Arr::sortRecursive($this->toArray()), JSON_THROW_ON_ERROR));
    }

    private function checkFilter(?User $author): void
    {
        try {
            FilterTree::validate($this->filter, CrmEntity::from($this->entity));
            if ($this->filter !== null && $author instanceof User) {
                resolve(CrmEntity::from($this->entity)->query())->for($author, new ListQuery(filter: $this->filter));
            }
        } catch (ValidationException $error) {
            throw ValidationException::withMessages(['trigger' => __('sequences::trigger.invalid_filter', ['reason' => (string) Arr::first(Arr::flatten($error->errors()))])]);
        } catch (HttpException) {
            throw ValidationException::withMessages(['trigger' => __('sequences::trigger.filter_denied')]);
        }
    }
}
