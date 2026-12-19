<?php

declare(strict_types=1);

namespace App\Actions\CustomAttributes;

use App\Actions\Company\UpdateCompany;
use App\Actions\Note\UpdateNote;
use App\Actions\Opportunity\UpdateOpportunity;
use App\Actions\People\UpdatePeople;
use App\Actions\Task\UpdateTask;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Queries\ViewerZone;
use App\Rules\ValidCustomAttributes;
use App\Support\CustomAttributes\CustomAttributeInput;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Relaticle\CustomAttributes\Enums\FieldDataType;
use Relaticle\CustomAttributes\Facades\CustomAttributesType;

final readonly class SetCustomAttributeValue
{
    public function __construct(private CustomAttributeInput $input) {}

    public function execute(User $user, Model $record, CustomAttribute $attribute, mixed $value): void
    {
        abort_unless($user->can('update', $record), 403);

        $workspaceId = (string) $record->getAttribute('workspace_id');
        $entityType = $record->getMorphClass();
        $values = $this->input->normalize($workspaceId, $entityType, [$attribute->code => $this->listed($attribute, $value)], ViewerZone::lenient($user->effectiveTimezone()));

        Validator::make(['custom_attributes' => $values], new ValidCustomAttributes($workspaceId, $entityType, ignoreEntityId: $record->getKey())->toRules($values))->validate();

        $data = ['custom_attributes' => $values];

        match (true) {
            $record instanceof People => resolve(UpdatePeople::class)->execute($user, $record, $data),
            $record instanceof Company => resolve(UpdateCompany::class)->execute($user, $record, $data),
            $record instanceof Opportunity => resolve(UpdateOpportunity::class)->execute($user, $record, $data),
            $record instanceof Task => resolve(UpdateTask::class)->execute($user, $record, $data),
            $record instanceof Note => resolve(UpdateNote::class)->execute($user, $record, $data),
            default => abort(403),
        };
    }

    // A copied list arrives as one line of text, one item per comma or line.
    private function listed(CustomAttribute $attribute, mixed $value): mixed
    {
        if (! is_string($value) || CustomAttributesType::getFieldType($attribute->type)->dataType !== FieldDataType::MULTI_CHOICE) {
            return $value;
        }

        return array_values(array_filter(array_map(trim(...), preg_split('/[,\n]/', $value) ?: []), static fn (string $item): bool => $item !== ''));
    }
}
