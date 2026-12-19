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
        abort_unless($attribute->tenant_id === $workspaceId && $attribute->entity_type === $entityType, 403);
        $values = $this->input->normalize($workspaceId, $entityType, [$attribute->code => $this->pasted($attribute, $value)], ViewerZone::lenient($user->effectiveTimezone()));

        $key = "custom_attributes.{$attribute->code}";
        Validator::make(
            ['custom_attributes' => $values],
            new ValidCustomAttributes($workspaceId, $entityType, ignoreEntityId: $record->getKey())->toRules($values),
            attributes: [$key => $attribute->name, "{$key}.*" => $attribute->name],
        )->validate();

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

    // The value menu copies a list one item per line. Text pasted from elsewhere may hold one item per comma.
    private function pasted(CustomAttribute $attribute, mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return match (CustomAttributesType::getFieldType($attribute->type)->dataType) {
            FieldDataType::MULTI_CHOICE => array_values(array_filter(
                array_map(trim(...), preg_split(str_contains($value, "\n") ? '/\R/' : '/,/', $value) ?: []),
                static fn (string $item): bool => $item !== '',
            )),
            FieldDataType::BOOLEAN => match (mb_strtolower(trim($value))) {
                'yes', mb_strtolower(__('Yes')) => true,
                'no', mb_strtolower(__('No')) => false,
                default => $value,
            },
            default => $value,
        };
    }
}
