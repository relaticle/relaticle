<?php

declare(strict_types=1);

namespace App\Domain\Records\Actions;

use App\Domain\Records\Data\RecordInput;
use App\Domain\Records\Data\SeenValue;
use App\Enums\CrmEntity;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes one field of a record, unless someone changed that field after the member saw it.
 */
final readonly class ChangeRecordField
{
    public function __construct(private UpdateRecord $update) {}

    /**
     * @return SeenValue the value the record holds now
     */
    public function execute(User $user, Company|People|Opportunity $record, mixed $value, SeenValue $seen): SeenValue
    {
        $field = $seen->field;
        abort_unless($user->can('update', $record), 403);
        abort_if($field instanceof CustomAttribute && $field->settings->read_only, 403);

        return DB::transaction(function () use ($user, $record, $value, $seen, $field): SeenValue {
            $record->refreshForUpdate();

            throw_unless($record->trashed() || $seen->isHeldBy($record), ValidationException::withMessages(['record' => __('filament/record-page.inline_edit.stale')]));

            $this->update->execute($user, $record, new RecordInput(
                CrmEntity::from($record->getMorphClass()),
                $field instanceof CustomAttribute ? ['custom_attributes' => [$field->code => $value]] : [$field => $value],
            ));

            return SeenValue::of($record, $field);
        });
    }
}
