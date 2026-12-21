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
use App\Models\CustomAttributeOption;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Queries\ViewerZone;
use App\Rules\ValidCustomAttributes;
use App\Support\CustomAttributes\CustomAttributeInput;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Relaticle\CustomAttributes\CustomAttributes;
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
        abort_if($attribute->settings->read_only || CustomAttributesType::getFieldType($attribute->type) === null, 403);
        $values = $this->input->normalize($workspaceId, $entityType, [$attribute->code => $this->pasted($attribute, $value, $user->effectiveTimezone())], ViewerZone::lenient($user->effectiveTimezone()));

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

    // The value menu copies what the cell shows: a list one item per line, a date in the display format.
    // Text pasted from elsewhere may hold one item per comma, or a date the parser reads on its own.
    private function pasted(CustomAttribute $attribute, mixed $value, string $zone): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return match (CustomAttributesType::getFieldType($attribute->type)?->dataType) {
            FieldDataType::MULTI_CHOICE => $this->items($attribute, $value),
            FieldDataType::BOOLEAN => $this->toggle($value),
            FieldDataType::DATE => $this->displayed($value, CustomAttributes::dateDisplayFormat() ?? 'M j, Y', null)?->toDateString() ?? $value,
            FieldDataType::DATE_TIME => $this->displayed($value, CustomAttributes::dateTimeDisplayFormat() ?? 'M j, Y H:i:s', $zone)?->utc()->toIso8601String() ?? $value,
            default => $value,
        };
    }

    /** @return list<string> */
    private function items(CustomAttribute $attribute, string $value): array
    {
        $whole = trim($value);
        if ($attribute->options->contains(static fn (CustomAttributeOption $option): bool => mb_strtolower((string) $option->name) === mb_strtolower($whole))) {
            return [$whole];
        }

        return array_values(array_filter(
            array_map(trim(...), preg_split(str_contains($value, "\n") ? '/\R/' : '/,/', $value) ?: []),
            static fn (string $item): bool => $item !== '',
        ));
    }

    private function toggle(string $value): mixed
    {
        $word = mb_strtolower(trim($value));
        $locales = (array) config('app.available_locales');
        $words = static fn (string $key): array => array_map(static fn (string $locale): string => mb_strtolower((string) __($key, locale: $locale)), $locales);

        return match (true) {
            in_array($word, ['true', '1', 'yes', ...$words('Yes')], true) => true,
            in_array($word, ['false', '0', 'no', ...$words('No')], true) => false,
            default => $value,
        };
    }

    // Read in the display format first, so 05/03 means what the copying member saw.
    private function displayed(string $value, string $format, ?string $zone): ?CarbonImmutable
    {
        $text = trim($value);
        $parsed = rescue(static fn (): ?CarbonInterface => Date::createFromFormat('!'.$format, $text, $zone), report: false);

        return $parsed instanceof CarbonInterface && $parsed->format($format) === $text ? CarbonImmutable::instance($parsed) : null;
    }
}
