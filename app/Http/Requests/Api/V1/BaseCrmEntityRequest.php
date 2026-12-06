<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\CrmEntity;
use App\Models\User;
use App\Rules\ValidCustomFields;
use App\Support\CustomFields\CustomFieldInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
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

        return $rules;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function crmRules(): array
    {
        $user = $this->authenticatedUser();
        $record = $this->existingRecord();

        return array_merge($this->entityRules($user), new ValidCustomFields(
            $user->currentWorkspace->getKey(),
            $this->entity()->value,
            ignoreEntityId: $record?->getKey(),
        )->toRules($this->input('custom_fields')));
    }

    protected function prepareForValidation(): void
    {
        $customFields = $this->input('custom_fields');

        if (! is_array($customFields)) {
            return;
        }

        $this->merge([
            'custom_fields' => resolve(CustomFieldInput::class)->normalize(
                $this->authenticatedUser()->currentWorkspace->getKey(),
                $this->entity()->value,
                $customFields,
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
