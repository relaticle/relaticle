---
name: custom-fields-development
description: Works with Relaticle's custom attributes engine in packages/CustomAttributes (Relaticle\CustomAttributes). Use when adding the UsesCustomFields trait to a model, rendering custom fields in Filament forms, tables, infolists, importers or exporters, adding or registering a field type, reading or saving values, or changing the custom-fields feature flags and tenant context.
---

# Custom Attributes Development

The engine lives in this repository as `packages/CustomAttributes`, namespace
`Relaticle\CustomAttributes`. It has no composer.json, no publishable config, no
migrations to publish and no `make:*` stubs. Config is `config/custom-fields.php`,
the view and lang namespace is `custom-fields::`, and the tables keep their
`custom_field*` names. Users see the word "custom attribute". Code keeps "custom field".

Read `.ai/relaticle/custom-fields.md` (compiled into AGENTS.md) first. It holds the
rules this skill does not repeat: tenant context, clearing values, retiring a type.

## When to Use This Skill

- Adding custom attributes to an Eloquent model
- Rendering custom fields in a Filament form, table, infolist, importer or exporter
- Adding or registering a field type
- Reading or saving values in code
- Changing a feature flag in `config/custom-fields.php`

## What the engine no longer does

Sections, field width, conditional visibility, validation rules (including
"required"), the per-attribute visibility settings (`visible_in_list`,
`visible_in_view`, `list_toggleable_hidden`) and the encryption toggle are deleted.
Do not add them back to a form, a chat tool, an MCP tool or the API.

- Every active attribute shows in lists, record pages, exports and Rela. Which columns a
  list shows is the user's choice in that list's View settings (`TablePreference`).
- `ValidationService` returns `nullable` plus the type's own value rules. Nothing reads a
  stored rule, and no attribute can be required.
- `App\Support\CustomFieldSettingsSchema::RETIRED` lists the retired settings. The settings
  form and `UpdateCustomFieldTool` refuse them. `SettingsMerger` keeps a stored value, so an
  attribute already stored as encrypted stays encrypted. New attributes are never encrypted.
- The `width`, `custom_field_section_id` and `validation_rules` columns and the
  `custom_field_sections` table still exist, unread.

## Models

Never use the package models directly. Use `App\Models\CustomField`,
`App\Models\CustomFieldOption` and `App\Models\CustomFieldValue`.
`AppServiceProvider` swaps them in with `CustomFields::useCustomFieldModel()`,
`useOptionModel()` and `useValueModel()`.

```php
use Relaticle\CustomAttributes\Models\Concerns\UsesCustomFields;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomFields;

final class Company extends Model implements HasCustomFields
{
    use UsesCustomFields;
}
```

The trait merges `custom_fields` into `$fillable` and saves the values after the model
saves. Pass `custom_fields` through the data array to `create()` or `update()`. Never call
`saveCustomFields()` or strip the key in an action.

## Filament Integration

The `Relaticle\CustomAttributes\Facades\CustomFields` facade returns a builder per surface:
`form()`, `table()`, `infolist()`, `importer()` and `exporter()`. Each builder returns one
flat field list.

Builder methods (`BaseBuilder`):
- `forSchema(Schema $schema)`: take the model from the form or infolist
- `forModel(Model|string $model)`: bind the model explicitly
- `only(['code1', 'code2'])`: include only these fields
- `except(['code1'])`: leave these fields out

```php
use Relaticle\CustomAttributes\Facades\CustomFields;

CustomFields::form()->forSchema($schema)->build();
CustomFields::infolist()->forSchema($schema)->build();

$table = CustomFields::table()->forModel(Company::class);
$table->columns();
$table->filters();

CustomFields::importer()->forModel(Company::class)->columns();
CustomFields::exporter()->forModel(Company::class)->columns();
```

`CustomFieldsPlugin` is registered on the app panel in `AppPanelProvider`.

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

`App\Enums\CustomFieldType` holds the keys the app references. The definitions live in
`packages/CustomAttributes/src/FieldTypeSystem/Definitions`. The app overrides `date`,
`date-time` and `rich-editor` and adds `domain` with `CustomFieldsType::register()` in
`AppServiceProvider`. A new type extends
`Relaticle\CustomAttributes\FieldTypeSystem\BaseFieldType` and is registered the same way.
Retire a type by deleting its definition from `FieldManager::DEFAULT_FIELD_TYPES` and keep its
`CustomFieldType` case. Stored rows still need a type name and a write format when a schema
lists them, and `CustomFieldType::from()` throws without the case. `FILE_UPLOAD` is the precedent.

The settings a type offers follow from its `FieldSchema`: `supportsMultiValue()` gives
"Allow multiple values" and "Maximum values", `supportsUniqueConstraint()` gives "Unique
per record type", and select, multi-select and tags input offer "Color the options".

## Feature Flags

`config/custom-fields.php` enables features with `FeatureConfigurator` and
`Relaticle\CustomAttributes\Enums\CustomFieldsFeature`. Check one with
`FeatureManager::isEnabled()`.

| Feature | Purpose |
|---------|---------|
| `FIELD_OPTION_COLORS` | Colored badges for options |
| `FIELD_MULTI_VALUE` | Several values per record for types that support it |
| `FIELD_UNIQUE_VALUE` | Unique per record type |
| `FIELD_CODE_AUTO_GENERATE` | Generate the code from the name |
| `UI_TABLE_COLUMNS` | Custom fields as table columns |
| `UI_TOGGLEABLE_COLUMNS` | Columns a user can hide and show |
| `SYSTEM_MULTI_TENANCY` | Tenant isolation |

## Tenant Context

`Relaticle\CustomAttributes\Services\TenantContextService` holds the custom-fields tenant.
`SetApiWorkspaceContext` sets it for API and MCP requests, and the package middleware sets
it in Filament. Every other write path (chat approval, jobs, webhooks, commands) runs inside
`resolve(App\Support\CurrentWorkspace::class)->within($workspace, fn () => ...)`, which binds
the workspace and the tenant together. Never hand-roll `setTenantId()` with a try/finally.

## Programmatic Access

```php
$fields = $company->customFields()->get();

$value = $company->getCustomFieldValue($customField);

$company->saveCustomFieldValue($customField, 'new value');
```

Writing `null` clears a value. Never skip an empty value on save.

## Database

- `custom_fields`: definitions (name, code, type, settings, active)
- `custom_field_options`: options for choice types
- `custom_field_values`: polymorphic values in type-specific columns (`string_value`,
  `text_value`, `integer_value`, `float_value`, `boolean_value`, `date_value`,
  `datetime_value`, `json_value`)
