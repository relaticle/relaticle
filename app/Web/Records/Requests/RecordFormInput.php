<?php

declare(strict_types=1);

namespace App\Web\Records\Requests;

use App\Enums\CrmEntity;
use App\Enums\CustomAttributeType;
use App\Models\CustomAttribute;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CustomAttributes\CustomAttributeInput;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Validator;
use Relaticle\CustomAttributes\Services\Phone\CountryPhoneService;

/**
 * Turns what a control of a React form sends into the value a custom attribute stores.
 */
final readonly class RecordFormInput
{
    public function __construct(private CustomAttributeInput $input, private CountryPhoneService $phones) {}

    /**
     * @param  Collection<string, CustomAttribute>  $definitions
     * @param  array<array-key, mixed>  $submitted
     * @return array<array-key, mixed>
     */
    public function read(CrmEntity $entity, Workspace $workspace, User $viewer, Collection $definitions, array $submitted): array
    {
        foreach ($submitted as $code => $value) {
            $submitted[$code] = match ($definitions->get($code)?->type) {
                CustomAttributeType::PHONE->value => $this->phoneNumbers($value),
                CustomAttributeType::DATE_TIME->value => $this->inViewerZone($value, $viewer),
                CustomAttributeType::EMAIL->value,
                CustomAttributeType::LINK->value,
                CustomAttributeType::DOMAIN->value,
                CustomAttributeType::TAGS_INPUT->value => is_array($value) ? array_values(array_filter($value, filled(...))) : $value,
                default => $value,
            };
        }

        return $this->input->normalize((string) $workspace->getKey(), $entity->value, $submitted, definitions: $definitions);
    }

    /**
     * What an error calls each attribute.
     *
     * @param  Collection<string, CustomAttribute>  $definitions
     * @return array<string, string>
     */
    public function names(Collection $definitions): array
    {
        return $definitions
            ->flatMap(static fn (CustomAttribute $attribute): array => ["custom_attributes.{$attribute->code}" => $attribute->name, "custom_attributes.{$attribute->code}.*" => $attribute->name])
            ->all();
    }

    private function phoneNumbers(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $numbers = [];

        foreach ($value as $entry) {
            $number = is_array($entry) && is_string($entry['number'] ?? null) ? trim($entry['number']) : '';

            if ($number !== '') {
                $numbers[] = $this->phones->formatToE164(is_string($entry['country'] ?? null) ? $entry['country'] : '', $number) ?? $number;
            }
        }

        return $numbers;
    }

    private function inViewerZone(mixed $value, User $viewer): mixed
    {
        return is_string($value) && Validator::make(['value' => $value], ['value' => ['date']])->passes()
            ? Date::parse($value, $viewer->effectiveTimezone())->toIso8601String()
            : $value;
    }
}
