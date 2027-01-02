<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Workspace;
use Pest\Browser\Api\AwaitableWebpage;

function inlineAttribute(Workspace $workspace, string $code, string $type = 'text', array $options = [], array $settings = [], string $entity = 'company'): CustomAttribute
{
    $attribute = CustomAttribute::factory()->create(['tenant_id' => $workspace->getKey(), 'entity_type' => $entity, 'code' => $code, 'name' => ucfirst($code), 'type' => $type, 'settings' => $settings, 'sort_order' => 0]);

    foreach ($options as $position => $name) {
        $attribute->options()->create(['tenant_id' => $workspace->getKey(), 'name' => $name, 'sort_order' => $position]);
    }

    return $attribute->load('options');
}

function inlineRow(string $field, string $inner = ''): string
{
    return "[data-editable=\"{$field}\"]".($inner === '' ? '' : " >> {$inner}");
}

function inlineValue(Company $company, CustomAttribute $attribute): mixed
{
    return $company->fresh('customAttributeValues.customAttribute')->getCustomAttributeValue($attribute);
}

function assertInlineSaved(AwaitableWebpage $page, string $field): AwaitableWebpage
{
    return $page->assertSeeIn(inlineRow($field, '[role=status]'), 'Saved');
}
