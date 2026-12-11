<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\CrmEntity;
use App\Models\User;
use App\Rules\ValidCustomAttributes;
use App\Support\CustomAttributes\CustomAttributeInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

abstract class BaseCrmEntityRequest extends FormRequest
{
    abstract protected function entity(): CrmEntity;

    /**
     * @return array<string, array<int, mixed>>
     */
    abstract protected function entityRules(User $user): array;

    /**
     * @return array<string, array<int, mixed>>
     */
    final public function rules(): array
    {
        if (config('scribe.generating') !== true) {
            return $this->crmRules();
        }

        // Scribe's workspace is never persisted, so these reads are always empty. Pretending keeps
        // docs generation off a database that a Laravel Cloud build reaches before `migrate` runs.
        $rules = [];

        DB::pretend(function () use (&$rules): void {
            $rules = $this->crmRules();
        });

        return Arr::except($rules, ValidCustomAttributes::RETIRED_KEY);
    }

    /**
     * @return array<string, array{description: string}>
     */
    public function bodyParameters(): array
    {
        return [
            'custom_attributes' => [
                'description' => 'Custom attribute values, as an object keyed by attribute code as `GET /v1/custom-attributes` lists them. Send `null` to clear a value. '
                    .'A link attribute takes a list of record IDs and replaces the links the record holds with that list, so send the whole list to keep the others; `[]` clears it. '
                    .'To move a record that a single-record link already holds elsewhere, send `{"ids": ["..."], "replace": true}`.',
            ],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function crmRules(): array
    {
        $user = $this->authenticatedUser();
        $record = $this->existingRecord();

        return array_merge($this->entityRules($user), new ValidCustomAttributes(
            $user->currentWorkspace->getKey(),
            $this->entity()->value,
            ignoreEntityId: $record?->getKey(),
        )->toRules($this->input('custom_attributes')));
    }

    protected function prepareForValidation(): void
    {
        $customAttributes = $this->input('custom_attributes');

        if (! is_array($customAttributes)) {
            return;
        }

        $this->merge([
            'custom_attributes' => resolve(CustomAttributeInput::class)->normalize(
                $this->authenticatedUser()->currentWorkspace->getKey(),
                $this->entity()->value,
                $customAttributes,
            ),
        ]);
    }

    protected function existingRecord(): ?Model
    {
        return collect($this->route()?->parameters() ?? [])
            ->first(fn (mixed $parameter): bool => $parameter instanceof Model);
    }

    private function authenticatedUser(): User
    {
        /** @var User */
        return $this->user();
    }
}
