<?php

declare(strict_types=1);

use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Support\CurrentWorkspace;
use Pest\Browser\Api\AwaitableWebpage;

function inlineAttribute(object $test, string $code, string $type, array $settings = []): CustomAttribute
{
    return CustomAttribute::factory()->create([
        'tenant_id' => $test->workspace->getKey(),
        'entity_type' => 'opportunity',
        'type' => $type,
        'code' => $code,
        'name' => ucfirst(str_replace('_', ' ', $code)),
        'settings' => $settings,
        'sort_order' => -1,
    ]);
}

function inlineOpportunity(object $test, array $customAttributes = []): Opportunity
{
    return resolve(CurrentWorkspace::class)->within($test->workspace, fn (): Opportunity => Opportunity::factory()
        ->recycle([$test->user, $test->workspace])
        ->create(['custom_attributes' => $customAttributes]));
}

function inlineValue(object $test, Opportunity $opportunity, CustomAttribute $attribute): mixed
{
    return resolve(CurrentWorkspace::class)->within($test->workspace, fn (): mixed => $opportunity->fresh()->load('customAttributeValues.customAttribute')->getCustomAttributeValue($attribute));
}

function opportunityPage(object $test, Opportunity $opportunity, int $width = 1440, int $height = 900): AwaitableWebpage
{
    return visitAs($test->user, "/app/{$test->workspace->slug}/opportunities/{$opportunity->getKey()}", $width, $height);
}

function inlineRow(string $code): string
{
    return "[data-editable-field=\"custom_attributes.{$code}\"]";
}
