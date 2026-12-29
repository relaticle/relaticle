<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\CrmEntity;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\User;
use App\Rules\ValidCustomAttributes;
use App\Services\Companies\CompaniesTable;
use App\Services\Records\RecordForm;
use App\Services\Records\RecordFormInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class RecordFormRequest extends FormRequest
{
    public function entity(): CrmEntity
    {
        return CrmEntity::from((string) $this->route('entity'));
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
                CrmEntity::People, CrmEntity::Opportunity => ['name' => ['required', 'string', 'max:255']],
            },
            'company' => ['nullable', 'string', Rule::exists('companies', 'id')->where('workspace_id', $workspace)],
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

    public function recordId(): ?string
    {
        $record = $this->route('record');

        return is_string($record) ? $record : null;
    }

    /**
     * What the create and update actions take.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        $values = Arr::except($this->validated(), ['company', 'originals', RecordForm::RELATIONS, ValidCustomAttributes::RETIRED_KEY]);

        if ($this->exists(RecordForm::RELATIONS)) {
            $linked = collect($this->array(RecordForm::RELATIONS))->groupBy(static fn (string $key): string => Str::before($key, ':'));

            foreach ([CrmEntity::People, CrmEntity::Opportunity] as $type) {
                $values["{$type->value}_ids"] = array_values($linked->get($type->value, collect())->map(static fn (string $key): string => Str::after($key, ':'))->all());
            }
        }

        if ($this->recordId() === null && $this->filled('company')) {
            $company = $this->string('company')->toString();
            $values += $this->entity() === CrmEntity::People ? ['company_id' => $company] : ['company_ids' => [$company]];
        }

        return $values;
    }

    protected function prepareForValidation(): void
    {
        $submitted = $this->input('custom_attributes');

        if (! is_array($submitted)) {
            return;
        }

        /** @var User $viewer */
        $viewer = $this->user();

        $this->merge(['custom_attributes' => resolve(RecordFormInput::class)->read($this->entity(), resolve(CompaniesTable::class)->workspace(), $viewer, $this->definitions(), $submitted)]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function relationRules(): array
    {
        return [
            RecordForm::RELATIONS => ['present', 'array'],
            RecordForm::RELATIONS.'.*' => ['string', 'regex:/^(people|opportunity):[0-9a-z]+$/i'],
        ];
    }

    /**
     * @return Collection<string, CustomAttribute>
     */
    private function definitions(): Collection
    {
        return resolve(RecordForm::class)->shown(resolve(CompaniesTable::class)->workspace(), $this->entity())->keyBy('code');
    }

    private function workspaceId(): string
    {
        return (string) resolve(CompaniesTable::class)->workspace()->getKey();
    }

    /**
     * @return list<string>
     */
    private function memberIds(): array
    {
        return array_values(User::query()->memberOf(resolve(CompaniesTable::class)->workspace())->pluck('id')->map(strval(...))->all());
    }
}
