<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\CustomAttribute;
use App\Models\CustomAttributeOption;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;

/**
 * @mixin CustomAttribute
 *
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class CustomAttributeResource extends JsonApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toAttributes(Request $request): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'type' => $this->type,
            'entity_type' => $this->entity_type,
            'required' => false,
            'unique' => $this->settings->unique_per_entity_type,
            'options' => $this->whenLoaded('options', fn () => $this->options->map(fn (CustomAttributeOption $option): array => [
                'label' => $option->name,
                'value' => $option->id,
                'category' => $option->settings->category?->value,
            ])->all()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
