<?php

declare(strict_types=1);

namespace App\Web\Records\Requests;

use App\Domain\Records\Data\SeenValue;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use App\Rules\ValidCustomAttributes;
use App\Support\CurrentWorkspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordForm;
use App\Web\Records\Support\RecordFormInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;

final class RecordFieldRequest extends FormRequest
{
    private string|CustomAttribute $field;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'seen' => ['required', 'string'],
            // The action that saves a built-in column checks whose record or member it names.
            ...$this->field instanceof CustomAttribute
                ? new ValidCustomAttributes((string) $this->workspace()->getKey(), $this->records()->entity()->value, ignoreEntityId: (string) $this->route('record'), definitions: $this->definitions())->toRules($this->input('custom_attributes'))
                : [$this->field => ['present', 'nullable', 'string']],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return resolve(RecordFormInput::class)->names($this->definitions());
    }

    public function value(): mixed
    {
        return $this->field instanceof CustomAttribute
            ? $this->input("custom_attributes.{$this->field->code}")
            : $this->input($this->field);
    }

    public function seen(): SeenValue
    {
        return new SeenValue($this->field, $this->string('seen')->toString());
    }

    protected function prepareForValidation(): void
    {
        $this->field = resolve(RecordForm::class)->editable($this->records(), $this->workspace(), (string) $this->route('field')) ?? abort(404);

        if (! $this->field instanceof CustomAttribute) {
            $this->merge([$this->field => $this->input('value')]);

            return;
        }

        /** @var User $viewer */
        $viewer = $this->user();
        $submitted = [$this->field->code => $this->input('value')];

        $this->merge(['custom_attributes' => resolve(RecordFormInput::class)->read($this->records()->entity(), $this->workspace(), $viewer, $this->definitions(), $submitted)]);
    }

    /**
     * @return Collection<string, CustomAttribute>
     */
    private function definitions(): Collection
    {
        return $this->field instanceof CustomAttribute ? collect([$this->field->code => $this->field]) : collect();
    }

    private function records(): RecordPage
    {
        $records = $this->route('records');

        return $records instanceof RecordPage ? $records : RecordPage::from((string) $records);
    }

    private function workspace(): Workspace
    {
        $workspace = resolve(CurrentWorkspace::class)->get();
        abort_unless($workspace instanceof Workspace, 404);

        return $workspace;
    }
}
