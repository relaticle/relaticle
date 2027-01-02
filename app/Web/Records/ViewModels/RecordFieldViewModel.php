<?php

declare(strict_types=1);

namespace App\Web\Records\ViewModels;

use App\Domain\Records\Data\SeenValue;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordForm;
use Illuminate\Contracts\Support\Arrayable;

/**
 * One field of a record as its editor opens it.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class RecordFieldViewModel implements Arrayable
{
    public function __construct(
        private RecordPage $records,
        private Company|People|Opportunity $record,
        private string|CustomAttribute $field,
        private User $user,
        private Workspace $workspace,
        private RecordForm $form,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            ...$this->form->editor($this->records, $this->record, $this->field, $this->workspace, $this->user),
            'seen' => SeenValue::of($this->record, $this->field)->fingerprint,
        ];
    }
}
