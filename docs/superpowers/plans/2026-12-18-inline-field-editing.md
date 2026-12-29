# Inline Field Editing Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** On the company, person and opportunity record pages, a member clicks a value and changes only that field. PR 1 opens a one-field modal for every type, and PR 2 draws the same Filament component in place for simple types.

**Architecture:** One adapter class, `App\Filament\Components\Infolists\EditableField`, resolves an entry name to its form component and write target, decorates the existing entries, and saves through `UpdateCompany` / `UpdatePeople` / `UpdateOpportunity`. Those actions gain an optional expected `updated_at` and refuse a stale save. `HasRecordPageLayout` hosts the Livewire entry points: the `editField` modal action (PR 1) and the one-field `inlineEditForm` (PR 2).

**Tech Stack:** Laravel, Filament 5 (actions, schemas, infolists), Livewire 4, Alpine, Pest 5 (Livewire and Browser plugins), PostgreSQL.

**Spec:** `docs/superpowers/specs/2026-12-18-inline-field-editing-design.md`

> Revised 2026-12-29: the conflict check compares the value of the edited field, not the record's `updated_at`. `App\Data\SeenValue` replaces `$expectedUpdatedAt`, and `$editSeen` replaces `$editLoadedAt`. The tasks below keep the first version. The spec's section on the conflict check holds the current rule.

## Global Constraints

- Every write goes through the update actions. `EloquentWriteOutsideActionRule` fails a write in `App\Filament`.
- No field type is named in `EditableField` or the page. Custom attribute components come from `CustomAttributes::form()->only([$code])->build()`. Native components come from the resource's own `form()`.
- Nothing from the browser names a column, a model class or an action. Only entry names from the server allowlist.
- The preview slide-over (`isEmbedded`) stays read-only.
- User-facing strings go through `__()` in `lang/{en,de,es,fr,it}/filament/record-page.php`, under a new `inline_edit` key. No em-dashes. Say "custom attribute", "person", "opportunity".
- Methods under 60 lines (`MethodLengthRule`). Every parameter and return typed. Dates are `CarbonImmutable`, never `Carbon`.
- No comments in tests, `mutates(...)` at the top of each new test file. No `down()` and no migration (none is needed).
- Commits follow Spatie conventions, with no Co-Authored-By trailer. PR 1 works on branch `feat/inline-field-editing-modal` and PR 2 on `feat/inline-field-editing-in-place` (cut from PR 1's branch), never `main`. Commit subjects are `type(scope): lowercase subject`.
- Local loop per task: `vendor/bin/pint --dirty --format agent`, then the task's tests with `php -d memory_limit=1G vendor/bin/pest --compact --no-tia <file>`. On this machine prefix `DB_PORT=5433 DB_USERNAME=postgres` (`.env.testing` says 5432), and rebuild with `RELATICLE_CLOUD=true` before browser runs, because the post-checkout hook builds without Cloud.

## Review Focus

1. A custom attribute with `settings.read_only = true` shows no pencil and `editField` refuses it. Test in Task 3.
2. A value changed in another tab after the page rendered: the open modal refuses on save, but the next modal opened after a re-render saves. Test in Task 3.
3. A chip that links to another record (company on a person) still navigates on click, and only its pencil opens the editor. Test in Task 4 (HTML: the chip `href` survives decoration).
4. Clearing a select or a date in place stores null, not an empty string. Test in Task 6.
5. A member whose role changes to viewer while the page is open gets a 403 on save, not a silent write. Test in Task 3.

---

## File Structure

| File | Responsibility |
|---|---|
| `app/Exceptions/StaleRecordException.php` (create) | Thrown by the update actions when the expected `updated_at` differs |
| `app/Actions/{Company,People,Opportunity}/Update*.php` (modify) | Optional `?CarbonImmutable $expectedUpdatedAt = null` and the check |
| `app/Filament/Components/Infolists/EditableField.php` (create) | Resolve, component, decorate, save, editsInPlace |
| `app/Filament/Concerns/HasRecordPageLayout.php` (modify) | `editField` action, Edit all `->using()`, `$editLoadedAt`, PR 2 Livewire methods and `inlineEditForm` |
| `app/Filament/Components/Infolists/RecordDetails.php` (modify) | Passes `$editable` and decorates entries |
| `app/Filament/Components/Infolists/RecordOverview.php` (modify) | Decorates highlights and the stage bar |
| `resources/views/filament/app/record-overview-stage.blade.php` (modify) | Stage step click (PR 1: opens modal, PR 2: saves) |
| `resources/views/filament/app/inline-edit-entry.blade.php` (create, PR 2) | Row swap: read entry or `inlineEditForm`, thin Alpine layer |
| `lang/{en,de,es,fr,it}/filament/record-page.php` (modify) | `inline_edit.*` strings |
| `tests/Feature/Filament/RecordFieldEditingTest.php` (create) | Feature tests for PR 1 and PR 2 server paths |
| `tests/Browser/CRM/InlineFieldEditingTest.php` (create, PR 2) | Browser tests for in-place editing |

---

# Task 0: spike (throwaway, before PR 1). Done 2026-12-18

**Result:** both questions answered, and the PR 2 design stands. The spike branch was deleted.
- A Filament form drawn inside an infolist row works. A `ViewEntry` view renders the page's form with
  `{{ $getLivewire()->spikeForm }}`. The custom-attribute select (Filament's JS select, `role=option`)
  opened inside the 335px rail without clipping, saved on pick through `UpdateOpportunity`, survived a
  reload, and Escape returned the row to read state. The tabs and the Details rail kept working.
  Chromium and WebKit both passed, with no page errors from the spike code.
- **Correction (Tasks 6 and 7):** calling `->live()->afterStateUpdated()` on fields taken from
  `CustomAttributes::form()->build()` does nothing. `FormContainer` regenerates its fields from a
  closure on every pass, so outside changes are lost. The fix, proven in the spike, is a hook in the
  package: `FormContainer::configureFieldsUsing(?Closure $callback): static`, applied to each field in
  `generateSchema()`. It is generic and never uses `App`, so the package boundary holds.
- **Confirmed (Task 2):** `$resource::form(Schema::make($this))->getFlatFields(withHidden: true)[$column]`
  returns the native field. The account owner picker rendered alone in a modal and saved through
  `UpdateCompany`.

Original spike steps, kept for the record:

Proves the two things this plan assumes but nothing in the codebase shows yet. Time-boxed to half a
day. No tests, never merged, branch deleted afterwards.

**Branch:** `spike/inline-field-editing` from `main`.

- [ ] **Step 1: A Filament form inside an infolist row, saving on pick**

On `ViewOpportunity` only, hard-code the stage row:
- A page property `$spikeEditing`.
- A one-field form (`spikeForm`, state path `spikeData`) holding `CustomAttributes::form()->only(['stage'])->build()`, with the select made `->live()->afterStateUpdated(...)`.
- A click on the stage highlight sets `$spikeEditing`, and the row renders `{{ $this->spikeForm }}` in place of the entry.
- Picking an option calls `UpdateOpportunity` with `['custom_attributes' => ['stage' => $value]]`, clears `$spikeEditing` and re-renders.

Pass when all of these hold, checked with agent-browser in Chromium and with
`--browser safari` (or by hand in Safari):
- the select draws inside the row and its dropdown opens without clipping
- picking an option saves and the row shows the new stage
- the rest of the infolist keeps its state, and the Details rail and tabs still work
- Escape can be wired to clear `$spikeEditing`

- [ ] **Step 2: One native component taken out of the resource form**

On `ViewCompany`, add a throwaway action whose schema is the `account_owner_id` field taken from
`CompanyResource::form($schema)`. Name the exact Filament method that finds it (`getFlatFields()`,
`getComponent()` or another). Pass when the modal shows the member picker with its options, and
saving through `UpdateCompany` stores the new owner.

- [ ] **Step 3: Report and correct the plan**

Write down for the user: what worked, what didn't, and the exact Filament calls used. Then edit Tasks
2, 6 and 7 of this plan where the spike proved them wrong. If Step 1 fails (a form cannot sit inside
an infolist row cleanly), stop and bring the PR 2 design back to the user before Task 1 starts.

- [ ] **Step 4: Delete the spike branch**

```bash
git checkout main && git branch -D spike/inline-field-editing
```

---

# PR 1: the server path and the modal

### Task 1: Conflict check in the update actions and Edit all

> Revised during execution: Edit all routes through the update action but sends no expected `updated_at`, because `ProtectLinkedInEdits` already gives it a field-level conflict rule (`LinkedInEditConflictTest`). The stale test below moves to the `editField` modal in Task 3.

**Files:**
- Create: `app/Exceptions/StaleRecordException.php`
- Modify: `app/Actions/Company/UpdateCompany.php`, `app/Actions/People/UpdatePeople.php`, `app/Actions/Opportunity/UpdateOpportunity.php`
- Modify: `app/Filament/Concerns/HasRecordPageLayout.php` (the `EditAction` in `recordActions()`, around line 334)
- Modify: `lang/{en,de,es,fr,it}/filament/record-page.php`
- Test: `tests/Feature/Filament/RecordFieldEditingTest.php`

**Interfaces:**
- Produces: `UpdateCompany::execute(User $user, Company $company, array $data, ?CarbonImmutable $expectedUpdatedAt = null): Company` (same shape for `UpdatePeople` and `UpdateOpportunity`). Throws `App\Exceptions\StaleRecordException` before writing when `$expectedUpdatedAt` is set and `! $record->updated_at->equalTo($expectedUpdatedAt)`.
- Produces: `#[Locked] public ?string $editLoadedAt = null;` on `HasRecordPageLayout`, holding the ISO-8601 `updated_at` captured when an editor opens. Later tasks reuse it.
- Produces: `private function notifyStale(): void` on the trait. It sends a warning notification with `__('filament/record-page.inline_edit.stale')`.

- [ ] **Step 1: Create the branch and commit the spec and this plan**

```bash
git checkout -b feat/inline-field-editing-modal
git add -f docs/superpowers/specs/2026-12-18-inline-field-editing-design.md docs/superpowers/plans/2026-12-18-inline-field-editing.md
git commit -m "docs: add inline field editing design and plan"
```

- [ ] **Step 2: Write the failing tests**

New file with `mutates(UpdateCompany::class, UpdatePeople::class, UpdateOpportunity::class, ViewCompany::class, ViewPeople::class, ViewOpportunity::class)`. The `beforeEach` matches `tests/Feature/Filament/RecordPageLayoutTest.php`: a user `withWorkspace()`, `actingAs`, `Filament::setTenant`. Copy its `railAction()` helper under a new name, `editAllAction()`, because a function declared in two test files is fatal.

```php
it('refuses an edit all save when the record changed after the modal opened', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme']);

    $page = livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->mountAction(editAllAction())
        ->fillForm(['name' => 'Acme Mine']);

    Company::query()->whereKey($company)->update(['name' => 'Acme Theirs', 'updated_at' => now()->addMinute()]);

    $page->callMountedAction()
        ->assertNotified(__('filament/record-page.inline_edit.stale'))
        ->assertActionMounted(editAllAction());

    expect($company->fresh()->name)->toBe('Acme Theirs');
});

it('saves an edit all change through the update action when nothing changed meanwhile', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Acme']);

    livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->callAction(editAllAction(), data: ['name' => 'Acme Two'])
        ->assertHasNoActionErrors();

    expect($company->fresh()->name)->toBe('Acme Two');
});
```

- [ ] **Step 3: Run the tests to verify they fail**

Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Feature/Filament/RecordFieldEditingTest.php`
Expected: the first test FAILS (the save goes through and the name becomes "Acme Mine"). The second passes already.

- [ ] **Step 4: Implement the check and wire Edit all**

- `StaleRecordException extends RuntimeException`, `final`, no body.
- In each action, check before `CustomAttributeMerger::merge` and outside the transaction.
- Edit all: add `->mountUsing(fn (Model $record) => $this->editLoadedAt = $record->updated_at?->toIso8601String())`. Keep Filament's default form fill: call `$action->fillForm(...)` / `$form->fill(...)` the way `EditAction`'s default `mountUsing` does, so the form still fills. Add `->using(fn (array $data, Model $record, EditAction $action): Model => ...)`: match on the record class to call the matching update action with `CarbonImmutable::parse($this->editLoadedAt)`. On `StaleRecordException`, call `$this->notifyStale()` then `$action->halt()`, which keeps the modal open with the input.
- Lang key `inline_edit.stale`, in en: "Someone else changed this record. Review the current values and try again." Translate it for de, es, fr and it.
- Existing callers pass nothing and keep working.

- [ ] **Step 5: Run the tests to verify they pass, plus the existing callers' tests**

Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Feature/Filament/RecordFieldEditingTest.php`
Expected: PASS.
Run: `composer test:affected`
Expected: PASS, including `RecordPageLayoutTest` ("shows a custom attribute saved through the rail edit without a reload") and the API, MCP and chat update tests.

- [ ] **Step 6: Commit**

```bash
git add app/Exceptions/StaleRecordException.php app/Actions app/Filament/Concerns/HasRecordPageLayout.php lang tests/Feature/Filament/RecordFieldEditingTest.php
git commit -m "feat(records): refuse stale updates and route edit all through the update actions"
```

---

### Task 2: `EditableField` resolve and save

**Files:**
- Create: `app/Filament/Components/Infolists/EditableField.php`
- Test: `tests/Feature/Filament/RecordFieldEditingTest.php` (the tests land in Task 3, through `editField`. This task ships with Task 3 in one commit)

**Interfaces:**
- Consumes: Task 1's `Update*::execute(..., ?CarbonImmutable $expectedUpdatedAt)`.
- Produces:

```php
final readonly class EditableField
{
    public function __construct(
        public string $key,              // entry name, e.g. 'custom_attributes.amount' or 'company.name'
        public ?string $column,          // native column, e.g. 'company_id', else null
        public ?CustomAttribute $customAttribute, // App\Models\CustomAttribute, else null
    ) {}

    public static function resolve(Company|People|Opportunity $record, string $key): ?self;
    public static function canEdit(Company|People|Opportunity $record): bool;
    /** @param class-string<resource> $resource */
    public function component(Schema $schema, string $resource): Component;
    public function save(User $user, Company|People|Opportunity $record, mixed $value, ?CarbonImmutable $expectedUpdatedAt): Company|People|Opportunity;
    public function statePath(): string; // 'custom_attributes.<code>' or the column
}
```

- [ ] **Step 1: Implement `resolve()`**

- Native allowlist as a private const keyed by model class: `Company::class => ['accountOwner.name' => 'account_owner_id']`, `People::class => ['company.name' => 'company_id']`, `Opportunity::class => ['company.name' => 'company_id', 'contact.name' => 'contact_id']`.
- Custom attributes: the key must start with `custom_attributes.`. The code is looked up in `resolve(WorkspaceCustomAttributes::class)->forEntity((string) $record->workspace_id, $record->getMorphClass())`, which must find an active field with `settings->read_only === false`.
- Anything else returns `null`.

- [ ] **Step 2: Implement `canEdit()`, `component()`, `statePath()` and `save()`**

- `canEdit()`: `Gate::allows('update', $record)`.
- `component()` for a custom attribute: `CustomAttributes::form()->only([$code])->build()`. Return the container as is: it carries the `custom_attributes.<code>` state path the update action expects. For a native field: `$resource::form(Schema::make($schema->getLivewire()))->getFlatFields(withHidden: true)[$column]` (proven in Task 0).
- `save()`: build the payload as `['custom_attributes' => [$code => $value]]` or `[$column => $value]`. Match the record class to `UpdateCompany`, `UpdatePeople` or `UpdateOpportunity` resolved from the container, and pass `$expectedUpdatedAt` through.

- [ ] **Step 3: Run static analysis on the new class**

Run: `vendor/bin/phpstan analyse app/Filament/Components/Infolists/EditableField.php`
Expected: no errors, and no `EloquentWriteOutsideActionRule` hit.

(No commit. Task 3 commits this class with its tests.)

---

### Task 3: The `editField` modal

**Files:**
- Modify: `app/Filament/Concerns/HasRecordPageLayout.php`
- Modify: `lang/{en,de,es,fr,it}/filament/record-page.php`
- Test: `tests/Feature/Filament/RecordFieldEditingTest.php`

**Interfaces:**
- Consumes: `EditableField::resolve/canEdit/component/save`, `$editLoadedAt`, `notifyStale()`.
- Produces: `public function editFieldAction(): Action`, named `EditableField::ACTION = 'editField'` (add the const to `EditableField`). It is mounted with `['field' => <entry name>]`.

- [ ] **Step 1: Write the failing tests**

Add a file helper `editField(string $field): TestAction` returning `TestAction::make('editField')->arguments(['field' => $field])`.

```php
it('saves one custom attribute from its own modal', function (): void {
    CustomAttribute::factory()->create(['tenant_id' => $this->workspace->getKey(), 'entity_type' => 'opportunity', 'type' => 'text', 'code' => 'deal_code', 'name' => 'Deal code']);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->callAction(editField('custom_attributes.deal_code'), data: ['custom_attributes' => ['deal_code' => 'NEW-002']])
        ->assertHasNoActionErrors()
        ->assertSee('NEW-002');
});

it('keeps the other custom attributes when one is saved', /* two text attributes, save one, assert the other kept its value */);

it('clears a custom attribute saved as empty', /* save null, assert getCustomAttributeValue() is null */);

it('saves a native field from its own modal', function (): void {
    $owner = User::factory()->create();
    $this->workspace->users()->attach($owner, ['role' => WorkspaceRole::Member->value]);
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->callAction(editField('accountOwner.name'), data: ['account_owner_id' => $owner->getKey()])
        ->assertHasNoActionErrors();

    expect($company->fresh()->account_owner_id)->toBe($owner->getKey());
});

it('refuses a company from another workspace on a person', /* other workspace company id → 403 or action error, company_id unchanged */);

it('keeps the input when the value fails validation', /* 'email' type custom attribute, data 'not-an-email' → assertHasActionErrors, assertActionMounted */);

it('refuses a field key outside the allowlist', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewCompany::class, ['record' => $company->getKey()])
        ->mountAction(editField('workspace_id'))
        ->assertActionNotMounted('editField');
});

it('refuses a read-only custom attribute', /* settings read_only true → assertActionNotMounted */);

it('does not let a viewer open the field modal', /* viewer setup as in RecordPageLayoutTest:614 → assertActionHidden or not mounted */);

it('refuses the save when the member became a viewer after the modal opened', /* mount as member, update pivot role to viewer, callMountedAction → assertForbidden or the value unchanged */);

it('refuses a stale save from the field modal and keeps the value', function (): void {
    CustomAttribute::factory()->create(['tenant_id' => $this->workspace->getKey(), 'entity_type' => 'opportunity', 'type' => 'text', 'code' => 'deal_code', 'name' => 'Deal code']);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);

    $page = livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->mountAction(editField('custom_attributes.deal_code'))
        ->fillForm(['custom_attributes' => ['deal_code' => 'MINE']]);

    Opportunity::query()->whereKey($opportunity)->update(['updated_at' => now()->addMinute()]);

    $page->callMountedAction()->assertNotified(__('filament/record-page.inline_edit.stale'));

    expect($opportunity->fresh()->getCustomAttributeValue('deal_code'))->toBe('OLD-001');
});

it('saves from a modal opened after another tab changed the record', /* bump updated_at first, then mount and save → value saved */);
```

Fill the commented bodies in the same style as the full tests above.

- [ ] **Step 2: Run the tests to verify they fail**

Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Feature/Filament/RecordFieldEditingTest.php`
Expected: the new tests FAIL with "action [editField] not found" or similar.

- [ ] **Step 3: Implement `editFieldAction()`**

- `Action::make(EditableField::ACTION)`, modal width `Width::Medium`.
- `->visible(fn (): bool => ! $this->isEmbedded && EditableField::canEdit($this->crmRecord()))`.
- `->modalHeading` is the field's label: the custom attribute's `name`, or the native component's label.
- `->mountUsing`: resolve the field from `$arguments['field']` and fail closed (`$action->cancel()`) when `resolve()` returns null. Store `$this->editLoadedAt` and fill the form from the record's current value at `statePath()`.
- `->schema(fn (Schema $schema, array $arguments) => $schema->components([$field->component($schema, static::getResource())]))`.
- `->action`: read the value at `statePath()` from `$data` and call `$field->save(auth()->user(), $this->crmRecord(), $value, CarbonImmutable::parse($this->editLoadedAt))`. On `StaleRecordException`, refresh the record and `forceRender()`, call `notifyStale()`, then close. On success, refresh and `forceRender()` as Edit all's `after()` does, and send a success notification `__('filament/record-page.inline_edit.saved')` ("Saved" in en).

- [ ] **Step 4: Run the tests to verify they pass**

Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Feature/Filament/RecordFieldEditingTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Filament app/Filament/Components/Infolists/EditableField.php lang tests/Feature/Filament/RecordFieldEditingTest.php
git commit -m "feat(records): edit one field from its own modal on record pages"
```

---

### Task 4: Decorate the rail, the highlights and the stage bar

**Files:**
- Modify: `app/Filament/Components/Infolists/EditableField.php` (add `decorate`)
- Modify: `app/Filament/Components/Infolists/RecordDetails.php` (`section()` and `entries()` gain `bool $editable = false`)
- Modify: `app/Filament/Components/Infolists/RecordOverview.php` (`components()` gains `bool $editable`, passes it to `highlightEntries()` and `stageEntry()`)
- Modify: `app/Filament/Concerns/HasRecordPageLayout.php` (passes `! $this->isEmbedded && EditableField::canEdit($this->crmRecord())`)
- Modify: `resources/views/filament/app/record-overview-stage.blade.php`
- Modify: the theme CSS the record page uses (`resources/css/filament/app/theme.css`), for the hover and pencil styles
- Test: `tests/Feature/Filament/RecordFieldEditingTest.php`

**Interfaces:**
- Produces: `public static function decorate(Entry $entry, Company|People|Opportunity $record): Entry`. When `resolve($record, $entry->getName())` is non-null, it merges these wrapper attributes: `data-editable-field="<key>"`, `data-loaded-at="<updated_at ISO-8601>"`, `role="button"`, `tabindex="0"`, `class="fi-editable-entry"`, and `x-on:click` plus `x-on:keydown.enter.prevent` / `x-on:keydown.space.prevent` running `$wire.mountAction('editField', {field: '<key>'})`. Use `Js::from`, the way `RecordOverview::mountRecordAction` does. Otherwise it returns the entry unchanged.
- Chip entries (`RecordChipEntry` with a `url`): do not put the click on the wrapper. Add an `afterContent` pencil icon button carrying the same handler, so the chip link still navigates.

- [ ] **Step 1: Write the failing tests**

```php
it('marks every editable detail and highlight for a member who can update', function (): void {
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->assertSeeHtml('data-editable-field="company.name"')
        ->assertSeeHtml('data-editable-field="contact.name"');
});

it('marks the stage bar as editable', /* create the stage field with options as RecordOverview::stageEntry expects, assert data-editable-field="custom_attributes.stage" */);

it('marks nothing for a viewer', /* viewer → assertDontSeeHtml('data-editable-field') */);

it('marks nothing in the preview slide-over', function (): void {
    $company = Company::factory()->recycle([$this->user, $this->workspace])->create();

    livewire(ViewCompany::class, ['record' => $company->getKey(), 'isEmbedded' => true])
        ->assertDontSeeHtml('data-editable-field');
});

it('keeps the linked chip navigating beside its pencil', /* person with company: assertSeeHtml the company view URL href and data-editable-field="company.name" */);
```

- [ ] **Step 2: Run them to verify they fail**

Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Feature/Filament/RecordFieldEditingTest.php --filter='marks|chip'`
Expected: FAIL (no `data-editable-field`).

- [ ] **Step 3: Implement `decorate()` and pass `$editable` through**

- In `RecordDetails::entries()`, apply `EditableField::decorate($entry, $record)` after the placeholder map when `$editable`.
- Make each stage step in `record-overview-stage.blade.php` a button that mounts `editField` with `custom_attributes.stage`. Pass `$editable` into the view data and render plain spans when it is false.
- CSS: `.fi-editable-entry` gets a hover background and a pencil (`lucide-pencil`, `size-menu-icon`) shown on hover and focus, plus a visible focus ring. Use theme tokens only.

- [ ] **Step 4: Run the tests to verify they pass, plus the layout suites**

Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Feature/Filament/RecordFieldEditingTest.php`
Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Feature/Filament --parallel --processes=4 --filter='(RecordPageLayoutTest|RecordPreviewTest|RecordHeaderActionsTest)::'`
Expected: all PASS.

- [ ] **Step 5: Verify in the browser**

Use the `agent-browser-relaticle` skill to sign in, open an opportunity, a company and a person, and click a detail, a highlight and a stage step. Each opens the one-field modal, and saving shows the new value. Take screenshots in light, dark and at 390px width. Open the list preview (eye icon) and confirm there is no hover and no pencil.

- [ ] **Step 6: Commit**

```bash
git add app resources lang tests/Feature/Filament/RecordFieldEditingTest.php
git commit -m "feat(records): open the field editor from details, highlights and the stage bar"
```

---

### Task 5: PR 1 gate

- [ ] **Step 1:** `vendor/bin/rector --dry-run`. Apply with `vendor/bin/rector` if it suggests changes.
- [ ] **Step 2:** `vendor/bin/phpstan analyse`. Expected: no new errors and no new baseline entries.
- [ ] **Step 3:** `composer test:lint`, then `composer test:arch`. Expected: PASS.
- [ ] **Step 4:** Push, open the pull request titled "Edit one field from its own modal on record pages" with `Refs #782`. Watch CI in the background: `gh run watch --exit-status $(gh run list --branch feat/inline-field-editing-modal --workflow Tests --limit 1 --json databaseId --jq '.[0].databaseId')`. Show the PR body draft to the user before posting.

---

# PR 2: the same component in place

Branch `feat/inline-field-editing-in-place` from PR 1's branch.

### Task 6: `inlineEditForm` and the in-place Livewire methods

**Files:**
- Modify: `packages/CustomAttributes/src/Filament/Integration/Builders/FormContainer.php` (add `configureFieldsUsing`)
- Modify: `app/Filament/Components/Infolists/EditableField.php` (add `editsInPlace`, and let `component()` take an optional field callback)
- Modify: `app/Filament/Concerns/HasRecordPageLayout.php`
- Test: `tests/Feature/Filament/RecordFieldEditingTest.php`

**Interfaces:**
- Produces on `FormContainer`: `public function configureFieldsUsing(?Closure $callback): static`. `generateSchema()` passes each generated field through the callback. Without this, field changes made from outside are lost (Task 0).
- `EditableField::component(Schema $schema, string $resource, ?Closure $configureField = null): Component`. For a custom attribute it forwards the callback to `configureFieldsUsing()`. For a native field it applies the callback to the field directly. Task 7 uses this to add `->live()->afterStateUpdated(...)`.
- Produces on `EditableField`: `public static function editsInPlace(Component $component): bool`. It returns true for `TextInput`, a non-multiple `Select`, `Radio`, `ToggleButtons` (non-multiple), `Toggle`, `Checkbox`, `DatePicker` and `DateTimePicker`, and false for everything else. It is keyed on the component class, never on the custom attribute type.
- Produces on the trait:
  - `#[Locked] public ?string $editingField = null;`
  - `public ?array $inlineEditData = [];`
  - `public function inlineEditForm(Schema $schema): Schema` with state path `inlineEditData`. Its components are `[$field->component(...)]` for `$editingField`, or none.
  - `public function startInlineEdit(string $field): void`. Resolves the field and fails closed. When the component does not edit in place, it calls `$this->mountAction(EditableField::ACTION, ['field' => $field])` instead. Otherwise it sets `$editingField`, `$editLoadedAt`, and fills the form from the record.
  - `public function saveInlineEdit(): void`. Validates `inlineEditForm`, saves through `EditableField::save()`, clears `$editingField`, refreshes and re-renders. On `StaleRecordException`: `notifyStale()`, refresh, clear `$editingField`.
  - `public function cancelInlineEdit(): void`. Clears `$editingField` and `$inlineEditData`.
  - `public function saveFieldValue(string $field, mixed $value, string $loadedAt): void`. For the stage bar: it sets the same form with `$value` and `$loadedAt`, then runs `saveInlineEdit()`. Validation comes from the component.

- [ ] **Step 1: Write the failing tests**

```php
it('saves a text custom attribute in place', function (): void {
    CustomAttribute::factory()->create(['tenant_id' => $this->workspace->getKey(), 'entity_type' => 'opportunity', 'type' => 'text', 'code' => 'deal_code', 'name' => 'Deal code']);
    $opportunity = Opportunity::factory()->recycle([$this->user, $this->workspace])->create(['custom_attributes' => ['deal_code' => 'OLD-001']]);

    livewire(ViewOpportunity::class, ['record' => $opportunity->getKey()])
        ->call('startInlineEdit', 'custom_attributes.deal_code')
        ->assertSet('editingField', 'custom_attributes.deal_code')
        ->set('inlineEditData.custom_attributes.deal_code', 'NEW-002')
        ->call('saveInlineEdit')
        ->assertSet('editingField', null)
        ->assertSee('NEW-002');
});

it('stores null when a select is cleared in place', /* select attribute with an option set → set null → saveInlineEdit → value null, not '' */);

it('stores null when a date is cleared in place', /* date attribute → same */);

it('opens the modal for a field that does not edit in place', /* 'multi-select' attribute → startInlineEdit → assertActionMounted(editField(...)) and editingField null */);

it('keeps the editor open with the input on a validation error', /* email attribute, 'nope' → saveInlineEdit → assertHasErrors, editingField unchanged */);

it('refuses a stale in-place save', /* startInlineEdit, bump updated_at, saveInlineEdit → notified stale, value unchanged */);

it('cancels without saving', /* start, set, cancelInlineEdit → editingField null, value unchanged */);

it('saves a stage picked on the stage bar', /* stage field with two options → call saveFieldValue('custom_attributes.stage', $optionId, $opportunity->updated_at->toIso8601String()) → stage saved */);

it('refuses an unknown key in place', /* startInlineEdit('workspace_id') → editingField null */);
```

- [ ] **Step 2: Run them to verify they fail**

Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Feature/Filament/RecordFieldEditingTest.php --filter='in place|stage bar|cancels'`
Expected: FAIL with "method startInlineEdit does not exist" or similar.

- [ ] **Step 3: Implement the methods and `editsInPlace()`**

- `->live()` behaviour belongs to the view (Task 7). The server methods stay plain.
- Keep each method under 60 lines. Share the save and stale handling with `editFieldAction()` through one private method, `private function saveEditableField(EditableField $field, mixed $value): bool`, which returns false when stale.

- [ ] **Step 4: Run the tests to verify they pass**

Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Feature/Filament/RecordFieldEditingTest.php`
Expected: PASS, PR 1 tests included.

- [ ] **Step 5: Commit**

```bash
git add app tests/Feature/Filament/RecordFieldEditingTest.php
git commit -m "feat(records): save a single field in place through the shared field adapter"
```

---

### Task 7: The row swap, the save timing and the browser layer

**Files:**
- Create: `resources/views/filament/app/inline-edit-entry.blade.php`
- Modify: `app/Filament/Components/Infolists/EditableField.php` (`decorate()` now calls `$wire.startInlineEdit(key)` and wraps the entry so the row can swap)
- Modify: `resources/views/filament/app/record-overview-stage.blade.php` (a step click calls `$wire.saveFieldValue(...)`)
- Modify: `resources/css/filament/app/theme.css`
- Modify: `lang/{en,de,es,fr,it}/filament/record-page.php` (`inline_edit.saving`, `inline_edit.saved`, `inline_edit.failed`, `inline_edit.retry`)
- Test: `tests/Browser/CRM/InlineFieldEditingTest.php`

**Interfaces:**
- Consumes: Task 6's Livewire methods and `$editingField`.
- The row renders the entry when `$getLivewire()->editingField !== $key`, and `{{ $getLivewire()->inlineEditForm }}` when it equals the key (proven in Task 0). The label stays put and the row keeps its height.
- Save timing, applied through `EditableField::component(..., $configureField)` (never by editing the built fields afterwards, see Task 0): `Select`, `Radio`, `ToggleButtons`, `Toggle`, `Checkbox`, `DatePicker` and `DateTimePicker` get `->live()->afterStateUpdated(fn () => $this->saveInlineEdit())`. `TextInput` gets `x-on:keydown.enter.prevent="$wire.saveInlineEdit()"` and a blur save that runs only when the input is valid. Escape anywhere in the row calls `$wire.cancelInlineEdit()`.
- One `role="status"` `aria-live="polite"` region per page announces `saving`, `saved` and `failed`. A failure keeps the input and shows a Retry button that calls `saveInlineEdit()`.
- Inline Alpine in the view only, with no new script file and no bundler change.

- [ ] **Step 1: Write the failing browser tests**

New file with `mutates(EditableField::class)` and `visitAs($user, $path, 1440, 900)`, as `tests/Browser/CRM/AddColumnMenuTest.php` does.

```php
it('edits a text attribute in place with Enter', /* click [data-editable-field="custom_attributes.deal_code"], type, press Enter, assertSee new value, input gone */);
it('opens the editor from the keyboard', /* focus the entry, press Enter → input visible */);
it('cancels with Escape and restores the value', /* open, type, Escape → old value shown */);
it('saves a select on pick', /* open select, choose option → value shown without Enter */);
it('keeps the editor open on a validation error', /* email attribute 'nope' + Enter → error text visible, input still shown */);
it('saves the stage from the stage bar', /* click second stage step → stage label updates */);
it('opens the modal for a multi-select', /* click → .fi-modal visible */);
it('fits the in-place editor on a phone', /* visitAs(..., 390, 844), open select, the dropdown fits within the viewport width */);
```

- [ ] **Step 2: Run them to verify they fail**

Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Browser/CRM/InlineFieldEditingTest.php`
Expected: FAIL. Clicks still open the modal.

- [ ] **Step 3: Implement the view, the decorate change and the stage click**

- [ ] **Step 4: Run the browser tests in Chromium, then WebKit**

Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Browser/CRM/InlineFieldEditingTest.php`
Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Browser/CRM/InlineFieldEditingTest.php --browser safari`
Expected: PASS in both. If WebKit alone fails, fix it and add `pest()->group('webkit')` to the file.

- [ ] **Step 5: Run the gates the change touches**

Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Browser/Panel/MenusTest.php`. A select dropdown drawn in place must keep the menu spec.
Run: `php -d memory_limit=1G vendor/bin/pest --compact --no-tia tests/Feature/Filament/RecordFieldEditingTest.php`
Expected: PASS.

- [ ] **Step 6: Verify in the browser**

Using `agent-browser-relaticle`, on each of the three record pages, edit a text, a select, a date, a toggle, the stage bar, and a record link (which opens the modal). Also try an empty value and the preview slide-over. Take screenshots in light, dark and at 390px width.

- [ ] **Step 7: Commit**

```bash
git add app resources lang tests/Browser/CRM/InlineFieldEditingTest.php
git commit -m "feat(records): draw simple fields' own controls in place on record pages"
```

---

### Task 8: PR 2 gate

- [ ] **Step 1:** `vendor/bin/rector --dry-run`, then `vendor/bin/phpstan analyse`, `composer test:lint` and `composer test:arch`. All clean.
- [ ] **Step 2:** Push, then open the pull request "Edit simple fields in place on record pages" against PR 1's branch (or `main` after PR 1 merges), with `Refs #782`. Show the PR body draft to the user before posting. Watch CI in the background as in Task 5, with `--branch feat/inline-field-editing-in-place`.
