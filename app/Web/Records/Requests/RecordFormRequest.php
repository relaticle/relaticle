<?php

declare(strict_types=1);

namespace App\Web\Records\Requests;

use App\Domain\Records\Data\RecordInput;
use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\User;
use App\Models\Workspace;
use App\Rules\ValidCustomAttributes;
use App\Support\CurrentWorkspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordForm;
use App\Web\Records\Support\RecordFormInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class RecordFormRequest extends FormRequest
{
    public function entity(): CrmEntity
    {
        return CrmEntity::tryFrom((string) $this->route('entity')) ?? $this->records()->entity();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $workspace = $this->workspaceId();

        return [
            ...match ($this->entity()) {
                CrmEntity::Company => [
                    'name' => ['required', 'string', 'max:255'],
                    'account_owner_id' => ['nullable', 'string', Rule::in($this->memberIds())],
                ],
                CrmEntity::Task => [
                    'title' => ['required', 'string', 'max:255'],
                    'assignee_ids' => ['present', 'array'],
                    'assignee_ids.*' => ['string', Rule::in($this->memberIds())],
                    ...$this->relationRules(),
                ],
                CrmEntity::Note => ['title' => ['required', 'string', 'max:'.Note::TITLE_MAX_LENGTH], ...$this->relationRules()],
                CrmEntity::People => [
                    'name' => ['required', 'string', 'max:255'],
                    'company_id' => ['nullable', 'string', Rule::exists('companies', 'id')->where('workspace_id', $workspace)],
                ],
                CrmEntity::Opportunity => [
                    'name' => ['required', 'string', 'max:255'],
                    'company_id' => ['nullable', 'string', Rule::exists('companies', 'id')->where('workspace_id', $workspace)],
                    'contact_id' => ['nullable', 'string', Rule::exists('people', 'id')->where('workspace_id', $workspace)],
                ],
            },
            'owner' => ['nullable', 'array:entity,id'],
            'owner.entity' => ['required_with:owner', Rule::in(array_map(static fn (RecordPage $records): string => $records->entity()->value, RecordPage::cases()))],
            'owner.id' => ['required_with:owner', 'string', Rule::exists(($this->owner() ?? CrmEntity::Company)->table(), 'id')->where('workspace_id', $workspace)],
            'originals' => ['array'],
            ...new ValidCustomAttributes($workspace, $this->entity()->value, ignoreEntityId: $this->recordId(), definitions: $this->definitions())->toRules($this->input('custom_attributes')),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return resolve(RecordFormInput::class)->names($this->definitions());
    }

    private function records(): RecordPage
    {
        $records = $this->route('records');

        return $records instanceof RecordPage ? $records : RecordPage::from((string) $records);
    }

    public function recordId(): ?string
    {
        $record = $this->route('record');

        return is_string($record) ? $record : null;
    }

    public function toInput(): RecordInput
    {
        return new RecordInput($this->entity(), $this->values(), $this->array('originals'));
    }

    /**
     * @return array<string, mixed>
     */
    private function values(): array
    {
        $values = Arr::except($this->validated(), ['owner', 'originals', RecordForm::RELATIONS, ValidCustomAttributes::RETIRED_KEY]);

        if ($this->exists(RecordForm::RELATIONS)) {
            $linked = collect($this->array(RecordForm::RELATIONS))->groupBy(static fn (string $key): string => Str::before($key, ':'));

            foreach ($this->records()->linkedTypes() as $type) {
                $values["{$type->value}_ids"] = array_values($linked->get($type->value, collect())->map(static fn (string $key): string => Str::after($key, ':'))->all());
            }
        }

        $owner = $this->owner();

        if ($this->recordId() === null && $owner instanceof CrmEntity) {
            $id = $this->string('owner.id')->toString();
            $links = "{$owner->value}_ids";

            return $this->entity() === CrmEntity::People
                ? [...$values, 'company_id' => $id]
                : [...$values, $links => array_values(array_unique([...Arr::wrap($values[$links] ?? []), $id]))];
        }

        return $values;
    }

    /** The record whose page the new one is made on. */
    private function owner(): ?CrmEntity
    {
        $entity = $this->input('owner.entity');

        return is_string($entity) ? CrmEntity::tryFrom($entity) : null;
    }

    protected function prepareForValidation(): void
    {
        $submitted = $this->input('custom_attributes');

        if (! is_array($submitted)) {
            return;
        }

        /** @var User $viewer */
        $viewer = $this->user();

        $this->merge(['custom_attributes' => resolve(RecordFormInput::class)->read($this->entity(), $this->workspace(), $viewer, $this->definitions(), $submitted)]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function relationRules(): array
    {
        return [
            RecordForm::RELATIONS => ['present', 'array'],
            RecordForm::RELATIONS.'.*' => ['string', 'regex:/^('.implode('|', array_column($this->records()->linkedTypes(), 'value')).'):[0-9a-z]+$/i'],
        ];
    }

    /**
     * @return Collection<string, CustomAttribute>
     */
    private function definitions(): Collection
    {
        return resolve(RecordForm::class)->shown($this->workspace(), $this->entity())->keyBy('code');
    }

    private function workspaceId(): string
    {
        return (string) $this->workspace()->getKey();
    }

    private function workspace(): Workspace
    {
        $workspace = resolve(CurrentWorkspace::class)->get();
        abort_unless($workspace instanceof Workspace, 404);

        return $workspace;
    }

    /**
     * @return list<string>
     */
    private function memberIds(): array
    {
        return array_values(User::query()->memberOf($this->workspace())->pluck('id')->map(strval(...))->all());
    }
}
