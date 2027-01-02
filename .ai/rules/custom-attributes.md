---
paths:
  - 'config/custom-attributes.php'
  - 'app/Models/CustomAttribute*.php'
  - 'app/Rules/ValidCustomAttributes.php'
  - 'packages/Chat/src/Services/**'
  - 'packages/ImportWizard/src/Data/EntityLink.php'
  - 'packages/CustomAttributes/**'
  - 'app/Enums/CustomAttributes/**'
  - 'app/Support/CustomAttributes/**'
  - 'app/Actions/**'
  - 'app/Jobs/**'
  - 'app/Http/Middleware/SetApiWorkspaceContext.php'
  - 'app/Http/Requests/Api/**'
  - 'app/Mcp/**'
  - 'packages/Enrichment/**'
---

# Custom Attributes

- Models using the `UsesCustomAttributes` trait handle `custom_attributes` automatically. Do NOT manually extract, strip, or call `saveCustomAttributes()` in actions
- The trait merges `'custom_attributes'` into `$fillable`, intercepts it during `saving`, and persists values during `saved`. Just pass `custom_attributes` through in the `$data` array to `create()`/`update()`
- Tenant context for the custom-attributes package is set in `SetApiWorkspaceContext` middleware via `TenantContextService::setTenantId()`. Actions don't need `withTenant()` wrappers
- In Filament, the package's own `SetTenantContextMiddleware` handles tenant context. No action-level code is needed there either
- `CustomAttributeValidationService` intentionally uses explicit `where('tenant_id', ...)` with `withoutGlobalScopes()`. This is defensive and correct; don't change it to rely on ambient state
- Every write path that is NOT a Filament panel request or behind `SetApiWorkspaceContext` (chat action approval, queued jobs, webhooks, commands) runs inside `CurrentWorkspace::within($workspace, fn () => ...)` before saving custom attributes. It binds the CRM workspace and the custom-attributes tenant together and restores both, also when the callback throws. Without the tenant, `TenantScope` reads no field definitions and `saveCustomAttributes` saves nothing. Never hand-roll the `TenantContextService::setTenantId()` try/finally in new code
- Writing null/empty for a custom attribute is how a value is cleared. Never skip or filter out "empty" values on save; only keys absent from the payload are left untouched. Verify any persistence change in both directions (set a value AND clear it), through both the panel form and the chat/API path
- Retire a field type by deleting its definition from `FieldManager::DEFAULT_FIELD_TYPES` in `packages/CustomAttributes` and keep its `CustomAttributeType` case. Stored rows still need a type name and a write format when a schema lists them, and `CustomAttributeType::from()` throws without the case. `FILE_UPLOAD` is the precedent
- Sections, field width, conditional visibility and validation rules were removed from `packages/CustomAttributes`, so no custom attribute is ever required. The REST API, MCP schema and chat tools still report `required` as `false` to keep their shape. The `width`, `custom_attribute_section_id` and `validation_rules` columns and the `custom_attribute_sections` table remain unread. These features are never a parity gap: do not add them back to a chat tool, an MCP tool or the API. No test reads for this, so a reviewer does
- Deleting a field definition is permanent: the package observer deletes its options and every stored value with it. `CustomAttributeDefinitionValidator::forDelete()` owns the gate the settings form applies: never a system-defined field, and an active field only when no record holds a value. `DeleteCustomAttribute` re-checks it inside the approving transaction
- Pass `attributeCode` to `CustomAttributes::writing()` whenever a write carries provenance (`source`, `confidence`, `reasoning`, `citations`), so sibling attributes written in the same save keep their own metadata (`AttributeAutofillTest`)
- Custom Livewire actions outside Filament's table action wrapper (`ValueMenu::act()`) enforce `Gate::allows('update', $model)` and refuse `read_only` attributes themselves (`AttributeAutofillTest`)

## An unlisted feature flag is off
`FeatureConfigurator::isEnabled()` returns `false` for a flag that `config/custom-attributes.php`
does not name, so a flag missing from the list switches its feature off without an error. The
config names every `CustomAttributesFeature` case today. A new case is added to `enable(...)` or
`disable(...)` on purpose. No test reads for this, so a reviewer does.

## Detect a link field by its definition, never by its type key
`custom_attributes.lookup_type` is gone. A field that links records has
`$field->relationshipDefinition() !== null` (target via `targetEntityType()`, multiplicity
via `allowsMultipleRecords()`). Two field types share that shape, `record` (a simple one-way
link) and `relationship` (paired, with cardinality), so a check on `type === 'record'` misses
half of them. Chat, REST, MCP, import, and validation all branch on the definition.
