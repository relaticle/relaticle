---
name: custom-attributes-development
description: Works with Relaticle's custom attributes engine in packages/CustomAttributes (Relaticle\CustomAttributes). Use when adding the UsesCustomAttributes trait to a model, giving a record type custom attributes, showing or editing them on a page of the app, importing or exporting them, adding or registering a field type, reading or saving values, or changing the custom-attributes feature flags and tenant context.
---

# Custom Attributes Development

The engine lives in this repository as `packages/CustomAttributes`, namespace
`Relaticle\CustomAttributes`. It has no composer.json, no publishable config, no
migrations to publish and no `make:*` stubs. Config is `config/custom-attributes.php`,
the lang namespace is `custom-attributes::`, and the tables keep their `custom_attribute*`
names. The engine draws nothing: the pages of the app do.

Read `.ai/guidelines/relaticle/custom-attributes.md` (compiled into AGENTS.md) first. It holds the
rules this skill does not repeat: tenant context, clearing values, retiring a type.

## When to Use This Skill

- Adding custom attributes to an Eloquent model
- Showing, editing, importing or exporting custom attributes
- Adding or registering a field type
- Reading or saving values in code
- Changing a feature flag in `config/custom-attributes.php`

## What the engine no longer does

Sections, field width, conditional visibility, validation rules (including
"required"), the per-attribute visibility settings (`visible_in_list`,
`visible_in_view`, `list_toggleable_hidden`) and the encryption toggle are deleted.
Do not add them back to a form, a chat tool, an MCP tool or the API.

- Every active attribute shows in lists, record pages, exports and Rela. Which columns a
  list shows is the user's choice in that list's View settings (`TablePreference`).
- `ValidationService` returns `nullable` plus the type's own value rules. Nothing reads a
  stored rule, and no attribute can be required.
- `App\Support\CustomAttributeSettingsSchema::RETIRED` lists the retired settings. The settings
  form and `UpdateCustomAttributeTool` refuse them. `SettingsMerger` keeps a stored value, so an
  attribute already stored as encrypted stays encrypted. New attributes are never encrypted.
- The `width`, `custom_attribute_section_id` and `validation_rules` columns and the
  `custom_attribute_sections` table still exist, unread.

## Models

Never use the package models directly. Use `App\Models\CustomAttribute`,
`App\Models\CustomAttributeOption` and `App\Models\CustomAttributeValue`.
`AppServiceProvider` swaps them in with `CustomAttributes::useCustomAttributeModel()`,
`useOptionModel()` and `useValueModel()`.

```php
use Relaticle\CustomAttributes\Models\Concerns\UsesCustomAttributes;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;

final class Company extends Model implements HasCustomAttributes
{
    use UsesCustomAttributes;
}
```

The trait merges `custom_attributes` into `$fillable` and saves the values after the model
saves. Pass `custom_attributes` through the data array to `create()` or `update()`. Never call
`saveCustomAttributes()` or strip the key in an action.

## Record types

`entities` in `config/custom-attributes.php` lists the record types that carry custom attributes, one
`EntityData` each, in the order the settings page shows them. `Relaticle\CustomAttributes\Support\Entities`
reads the list.

## Where each part is drawn

| Part | PHP | React |
|------|-----|-------|
| A cell of a list or a value of a record | `App\Web\Records\Presenters\RecordCells` | `table/CellValue.tsx` |
| A field of a record form | `App\Web\Records\Presenters\RecordForm` | `form/Control.tsx` |
| The history and the menu of a value | `Relaticle\CustomAttributes\Services\RecordValues` | `values/*` |
| The settings page | `App\Web\Attributes` | `pages/Workspace/Attributes.tsx` |
| Export columns | `Relaticle\CustomAttributes\Support\ExportColumns` | |
| Import columns | `packages/ImportWizard/src/Importers` | |

The React paths are below `resources/js/components`, the last page below `resources/js`. A new field type
needs a case in `RecordCells`, `RecordForm`, `CellValue.tsx` and `Control.tsx`, unless it draws like one that
is there.

## Field Types

| Type | Key |
|------|-----|
| Text | `text` |
| Textarea | `textarea` |
| Rich Editor | `rich-editor` |
| Number | `number` |
| Currency | `currency` |
| Email | `email` |
| Phone | `phone` |
| Link | `link` |
| Domain (system only) | `domain` |
| Date | `date` |
| Date and Time | `date-time` |
| Select | `select` |
| Multi Select | `multi-select` |
| Radio | `radio` |
| Checkbox | `checkbox` |
| Checkbox List | `checkbox-list` |
| Toggle | `toggle` |
| Toggle Buttons | `toggle-buttons` |
| Tags Input | `tags-input` |
| Color Picker | `color-picker` |
| Record | `record` |

`App\Enums\CustomAttributeType` holds the keys the app references. The definitions live in
`packages/CustomAttributes/src/FieldTypeSystem/Definitions`. The app overrides `date`,
`date-time` and `rich-editor` and adds `domain` with `CustomAttributesType::register()` in
`AppServiceProvider`. A new type extends
`Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType` and is registered the same way.
Retire a type by deleting its definition from `FieldManager::DEFAULT_FIELD_TYPES` and keep its
`CustomAttributeType` case. Stored rows still need a type name and a write format when a schema
lists them, and `CustomAttributeType::from()` throws without the case. `FILE_UPLOAD` is the precedent.

The settings a type offers follow from its `FieldSchema`: `supportsMultiValue()` gives
"Allow multiple values" and "Maximum values", `supportsUniqueConstraint()` gives "Unique
per record type", and select, multi-select and tags input offer "Color the options".

## Feature Flags

`config/custom-attributes.php` enables features with `FeatureConfigurator` and
`Relaticle\CustomAttributes\Enums\CustomAttributesFeature`. Check one with
`FeatureManager::isEnabled()`.

| Feature | Purpose |
|---------|---------|
| `FIELD_OPTION_COLORS` | Colored badges for options |
| `FIELD_MULTI_VALUE` | Several values per record for types that support it |
| `FIELD_UNIQUE_VALUE` | Unique per record type |
| `FIELD_CODE_AUTO_GENERATE` | Generate the code from the name |
| `SYSTEM_MULTI_TENANCY` | Tenant isolation |

## Tenant Context

`Relaticle\CustomAttributes\Services\TenantContextService` holds the custom-attributes tenant.
`SetApiWorkspaceContext` sets it for API and MCP requests, and a page of the app follows the
workspace that `OpenWorkspace` binds. Every other write path (chat approval, jobs, webhooks, commands) runs inside
`resolve(App\Support\CurrentWorkspace::class)->within($workspace, fn () => ...)`, which binds
the workspace and the tenant together. Never hand-roll `setTenantId()` with a try/finally.

## Programmatic Access

```php
$fields = $company->customAttributes()->get();

$value = $company->getCustomAttributeValue($customAttribute);

$company->saveCustomAttributeValue($customAttribute, 'new value');
```

Writing `null` clears a value. Never skip an empty value on save.

## Database

- `custom_attributes`: definitions (name, code, type, settings, active)
- `custom_attribute_options`: options for choice types
- `custom_attribute_values`: polymorphic values in type-specific columns (`string_value`,
  `text_value`, `integer_value`, `float_value`, `boolean_value`, `date_value`,
  `datetime_value`, `json_value`)
