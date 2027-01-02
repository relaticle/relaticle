# Inline field editing on record pages: click a value to change it

**Date:** 2026-12-18
**Status:** Design approved for planning. First slice of issue #782

## Summary

A sales user who changes one value on a record (a stage, an owner, an amount) today opens the header
Edit modal, finds the field among all the others, saves, and returns. This design lets them click the
value where it is shown and change only that value. Edit all stays for changes across several fields.

This slice covers the company, person and opportunity record pages, every field shown in the Details
rail, the Highlights and the opportunity stage bar. It ships as two pull requests.

## Why

Issue #782 holds the full product case, the competitor review and the scoring. The short version: the
common correction is one field, and it pays the cost of a full-form edit. Read mode stays the default
look. Controls appear only after the user clicks or presses a key.

## Decisions (2026-12-18)

| # | Question | Choice |
|---|---|---|
| 1 | Scope of this design | The shared server write path, the conflict check, and click-to-edit for every field on all three record pages. Undo, demoting Edit all, analytics and table editing are later slices |
| 2 | What a click opens | Staged. PR 1: a small modal holding only that field, for every field type. PR 2: every type but the rich editor edits on the page, in the row, its own panel or a popover |
| 3 | Where the conflict check lives | In `UpdateCompany`, `UpdatePeople` and `UpdateOpportunity`, as an optional `SeenValue`: the one field being edited and a fingerprint of the value the member saw. Null means no check. Until 2026-12-29 it was an expected `updated_at` for the whole record (see decision 11) |
| 4 | Edit all | Keeps its place in the header for now. It starts saving through the update action, but sends no seen value: it keeps its existing field-level conflict rule (see Edit all below) |
| 5 | The editing adapter | One class, `App\Filament\Components\Infolists\EditableField`. It resolves a field key to its form component, its write target and whether the member may edit it, and it decorates the existing entries. The page trait keeps only the Livewire entry points |
| 6 | PR 2's in-place controls | The same Filament form component the modal and Edit all use, drawn in the entry's row. No browser controls of our own for any field type |
| 7 | The preview slide-over (list page eye icon, `isEmbedded`) | Stays read-only, as today. Click-to-edit runs on the full record page only |
| 8 | A member who may not edit (added 2026-12-22) | The Details rail shows a lock and the reason under its heading. The reason comes from the policy: `update()` returns a `Response`, and `EditableField::lockedReason()` reads it through `Gate::inspect()`. Today only the Viewer role is refused. The slide-over shows no lock |
| 9 | A read-only custom attribute (added 2026-12-22) | Its row shows a lock instead of the pencil, with "Filled in automatically, so it can't be edited here." as its tooltip and accessible name. `settings->read_only` is the only per-field rule, set today by the integrations that write the value. A member who may not edit the record sees only the record-level lock |
| 10 | The Highlights cards (added 2026-12-22) | Read-only. A card's value edits in the Details rail, so one field has one editor on the page. The opportunity stage bar keeps its buttons. A list editor (domains, links, emails, phones) opens at the text editor's size and edge: the value column's width, 28px rows and the same 1px focus ring |
| 11 | What counts as a conflict (Manuk, 2026-12-29) | Only a change to the field being edited. A colleague, an email sync or an integration that changes another field of the same record never refuses the save. The first version compared `updated_at`, so any change to the record refused it |
| 12 | A deleted record (Manuk, 2026-12-30) | Read-only. Its fields and the stage bar open no editor, Edit is gone from the header and the menu, and the Details rail shows the lock with "This record is deleted. Restore it to edit it." `EditableField::canEdit()` owns the rule. The policy does not, because it answers for the role |

## Approaches considered

| | 1. Modal per field | 2. In place only | 3. Modal first, then in place (chosen) |
|---|---|---|---|
| Reuses the Edit all form's controls and validation | All of it | Partly, rebuilt as browser controls | All of it. PR 2 draws the same component in place |
| Keeps the page in view | Partly | Fully | Fully for simple types after PR 2 |
| Every field type works in the first release | Yes | No | Yes |
| Risk (Safari, keyboard, tests) | Low | High | Medium |

Option 3 was picked because PR 1 proves permissions, validation, clearing and conflicts once for every
type. PR 2 then changes only how simple types look.

PR 2 controls: browser controls written in Alpine (an input, a listbox, a native date input) were
rejected. They would rebuild each field type's control in JavaScript, which issue #782 rules out ("must
not reimplement 21 field types"). Drawing the Filament component in place costs one server round trip
to open an editor and reuses the control, options, formatting and validation.

Adapter shape: a single `EditableEntry` subclass was rejected because the entries are different types
(`RecordChipEntry`, the package's custom-attribute entries with their own formatting, the stage
`ViewEntry`). Replacing them would copy the package's display formatting. A component that nests the
original entry was rejected because Filament does not expect nested entries. `EditableField`
decorates the entries that already exist.

Conflict check placement: checking only inside the page was rejected because Edit all, the REST API,
MCP and chat would stay unprotected and a second rule would exist beside the action.

## Goals

- Every value in the Details rail and the stage bar opens an editor for that one field when the member
  may update the record. The Highlights cards stay read-only (decision 10).
- Every save goes through the entity's update action with only the changed key.
- A save is refused when the same field changed after the member started editing it, and the member
  sees the current value. A change to any other field does not refuse it (decision 11).
- Clearing a value works for every type.
- A member who may not edit the record sees why, once, under the Details heading, in the policy's words.

## Non-goals

- Undo, the analytics events, and moving Edit all into the "..." menu.
- Choosing per role who may edit a field. A field is either read-only for everyone or editable by
  every member who may update the record.
- Editing in tables or on boards.
- The record title (`name` in the header). It keeps Edit all for now.
- A version column. The field's own value carries the check.
- Editing in the preview slide-over that list pages open. It stays read-only.

## Anti-goals

- Always-visible inputs on the record page.
- An editor per entity or per field type that copies what the form builder already knows. This
  includes controls rebuilt in JavaScript.
- Any write from a page, entry or Livewire method that skips the update action.
- A browser request that names a column, a model class or an action.

## What a member sees

### Read state

- The value looks as it does today.
- When the member can update the record, hovering the value shows a soft background and a pencil.
  The whole value is the target. It is focusable, and Enter or Space opens the editor.
- An empty value keeps today's placeholder and is clickable the same way.
- A member without update permission sees no hover, no pencil, and nothing to click. A deleted record
  looks the same to everyone (decision 12).
- The preview slide-over shows the same values read-only, with no hover or pencil.
- Chips that link to another record (company, point of contact, account owner) keep their link.
  The pencil beside the chip opens the editor, and the chip itself still navigates.

### PR 1: a modal for every field

```
Stage  Proposal  ✎     →    ┌ Stage ─────────┐
                            │ [Proposal   ▾] │
                            │  Cancel   Save │
                            └────────────────┘
```

- The modal holds one field, built from the same component Edit all uses, so validation, options and
  the record pickers match.
- Save runs the update action and closes. The page shows the new value and a short success
  notification.
- A validation error keeps the modal open with the member's input.
- A conflict keeps the modal closed, refreshes the record, and shows a notification asking the member
  to apply the change again.

### PR 2: simple types in place

The control drawn in place is the field's own Filament component, the one the modal and Edit all
show: Filament's text input, select, date picker, toggle, money input. Only the save timing differs
by type:

| Field type | Saves |
|---|---|
| Text, email, phone, link (one value), number, currency | On Enter, or when focus leaves and the value is valid |
| Select, radio, toggle buttons | When an option is picked |
| Checkbox, toggle | At once |
| Date, date-time | When a value is picked or cleared |
| Opportunity stage bar | When a stage step is clicked. This runs the same save with the stage option, with no control drawn |

```
Stage  Proposal  ✎     →    Stage  [Proposal   ▾]   (Filament select, in the row)
```

Deviations found during the build (2026-12-19):
- The rich editor modal opens at `Width::FiveExtraLarge`.

Revised after review (2026-12-21), to match Attio:
- Email, phone, link and the record pickers edit in the row and open their own list panel at once. The
  panel checks each new value against the field's rules before adding it, and a click outside saves.
- Text area, date-time, multi-select, tags, checkbox list and color edit in a popover pinned to the row.
  A click outside saves and Escape cancels.
- Only the rich editor keeps the modal.
- A select's search list opens as soon as its row is clicked, and floats over the scrolling rail.
- Closing a field unchanged writes nothing.

Revised after review (2026-12-28):
- A phone, upright or on its side, does not edit in place. Its rows only show their values, and Edit in
  the details sheet or the record menu opens the full form. Tablets and desktops keep editing in place.
- A phone shows every value of a list and all of a long text, because no editor is there to reveal them.
- The opportunity stage bar only shows the stage on a phone, because its steps are 9 to 13px wide there. Move
  changes the stage.

Revised after review (2026-12-21, second pass):
- A yes or no field shows its value in read state. A click opens a small toggle in the row, and a flip
  saves.
- A date opens its calendar as soon as its row is clicked.
- A click outside an in-row select or date closes it without saving.
- Controls drawn in the row are 28px tall with a 1px focus ring, and the row keeps the height it had
  in read state.

- Escape cancels and restores the value. The label never moves, and the row keeps its height.
- A saving indicator shows beside the field, then a brief saved state. Both are announced through a
  `role="status"` region.
- A validation error shows under the input, which stays open with the member's input.
- A network or server failure keeps the input and offers Retry.
- `EditableField::surface()` picks where each type edits: the row, its own panel, a popover, or the
  modal (the rich editor only).

## How it is built

### The adapter: `EditableField`

`App\Filament\Components\Infolists\EditableField` is the one owner of what a record page may edit and
how. Both PRs go through it.

- **Resolve.** Given a record, the acting member and an entry name, it returns the field's single form
  component, its write target (a native column or a custom-attribute code), and whether the member may
  edit it. Anything else returns nothing.
  - The allowlist is the page's native editable fields plus the workspace's active custom attributes
    for the entity (`WorkspaceCustomAttributes`), minus read-only ones. Nothing from the browser names
    a column or a class.
  - Custom attributes: `CustomAttributes::form()->only([$code])->build()`, the builder every resource
    form uses. Every field type, its options, validation and clearing come from the package's field
    type registry. No field type is named in `EditableField`.
  - Native fields: the matching component from the resource's own `form()` (`account_owner_id` on
    company, `company_id` on person, `company_id` and `contact_id` on opportunity). The resource form
    stays the one owner of these components.
  - Entry names map to columns: `accountOwner.name` → `account_owner_id`, `company.name` →
    `company_id`, `contact.name` → `contact_id`.
  - Whether the member may edit is `EditableField::canEdit()`: the record is not deleted and
    `Gate::allows('update', $record)`. The update action checks the permission again when it saves.
- **Decorate.** Given an existing entry, it adds the click target, the field key and the hover
  state, through the entry's own wrapper attributes. Read-state formatting stays with the entry. It is applied once in `RecordDetails::entries()` for the Details rail. The
  stage bar in `RecordOverview` saves through its own buttons. On the embedded page (`isEmbedded`) and for a member without
  update permission it returns the entry unchanged.
- **Save.** Given a resolved field, a value and the fingerprint of the value the member saw, it calls the
  entity's update action with `['custom_attributes' => [$code => $value]]` or `[$column => $value]`.
  `CustomAttributeMerger` already keeps the values left out. The modal and the in-place editor both
  save through it, so one copy of the save exists.

### PR 1: the modal

- `HasRecordPageLayout` gains one Filament action, `editField`, mounted with the argument
  `['field' => <entry name>]`, the way `editNote` is mounted with `['note' => <id>]`
  (`RecordOverview::mountRecordAction`).
- It resolves the field through `EditableField`. An unknown or forbidden key fails the action.
- Its schema is the resolved component. It fills the form from the record, stores the
  fingerprint of that value, and on submit saves through `EditableField`.

### PR 2: the same component in place

- The page gets a one-field form, `inlineEditForm`, with its own state path. Its only component is the
  one `EditableField` resolves for the field being edited, so it is the same component as the modal's.
- Clicking a decorated entry sets `editingField` on the page, and the fingerprint of the value the editor
  opens with. That entry's row then renders `inlineEditForm` in place of the read value. Every other row
  stays an infolist entry.
- Save timing comes from the component: choice, toggle and date components are made `->live()` and save
  on change. Text and number components save on Enter or a valid blur. Escape clears `editingField`.
- Only the rich editor opens the `editField` modal. The decision of where a type edits lives in
  `EditableField::surface()`, keyed on the component's class, not on the custom-attribute type.

### The conflict check

Revised 2026-12-29 (decision 11). It compares one field's value, never the record's `updated_at`.

- `UpdateCompany`, `UpdatePeople` and `UpdateOpportunity` take an optional `?SeenValue $seen = null`.
  When it is set, the action locks and re-reads the record, compares the field with what the member
  saw, and refuses before it writes. The comparison runs behind the lock, so two saves at the same
  moment or in the same second are told apart.
- `App\Data\SeenValue` holds the field and a fingerprint of its value: an HMAC over the record, the
  field and the value, with a key derived from the app key. The value itself never reaches the browser
  because of the check, which matters for an encrypted attribute.
- Values are compared in the form `CanonicalValue` gives them, so a phone number, a link or a rich text
  that only looks different after formatting is not a change. The order of a list is a change, because
  the first email or phone is the main one.
- The seen value is the one the editor opened with. The page keeps it in a locked property
  (`$editSeen`). A stage bar button carries the fingerprint of the stage that render drew. A missing or
  forged fingerprint is refused as a conflict.
- Livewire re-reads the record on every request, so an edit from another tab or from the chat dock
  refuses only an editor that was already open on the older value, never the next one.
- Every other caller passes nothing and keeps today's behaviour: Edit all, the REST API, MCP, chat, the
  board, `ResetDemoAccountCommand`, `SyncGoodUsersCommand` and `SaveLinkedInProfile`.
- Known limits: an empty toggle and one set to no count as the same value. A phone number stored without
  its country code counts as changed once Edit all has rewritten it with one.

### Edit all

The header Edit button uses Filament's default save today and does not call the update action. It
moves to `->using()` with the update action, so Edit all gets the same permission and tenant rules.
Its form and look do not change.

Edit all sends no seen value (revised 2026-12-18, during Task 1). The person form already
has a field-level conflict rule, `Relaticle\Enrichment\ProtectLinkedInEdits`, pinned by
`tests/Feature/Enrichment/LinkedInEditConflictTest.php`: it keeps a LinkedIn URL saved while the form
was open, holds the draft only when both sides changed LinkedIn, and lets the last write win outside
the enrichment pilot. It writes many fields at once, so a check on one of them does not fit it. The
conflict check therefore applies to the new one-field editors only.

### Refreshing after a save

After any save the page reloads the record with `customAttributeValues.customAttribute.options` and
calls `forceRender()`, as the Edit all `after()` hook does today. The next edit takes its
fingerprint from the reloaded record.

### Browser code (PR 2)

- Only a thin Alpine layer: Escape and focus handling, the saving and saved states, and the
  `role="status"` announcement. It draws no field control.
- The server decides which fields are editable and which component draws each one.
- No new bundler or `dist/` file.

## Constraints

- Writes go through the update actions (`EloquentWriteOutsideActionRule`).
- Strings go through `__()` (`HardcodedUserFacingStringRule`).
- No em-dashes in copy. Use "custom attribute", "person" and "opportunity" in copy.
- Methods stay under 60 lines (`MethodLengthRule`).
- Tenant context in panel requests comes from the package middleware. No `TenantContextService`
  calls in the page.

## Testing

Feature tests through the View pages (Livewire), for each entity, covering one native field and one
custom attribute of each family in PR 1:

- an authorized save writes the value
- a member without update permission cannot mount `editField` and sees no pencil
- the embedded preview page renders no edit target
- an unknown field key fails
- a record link that points at another workspace's record is refused
- a validation error keeps the input
- clearing a value stores null
- a save is refused when its own field changed meanwhile, also within the same second, and goes through
  when only another field changed
- a value that only its formatting changed is not refused
- a deleted record opens no editor, and an editor left open while a colleague deletes the record closes
  with the reason and writes nothing
- Edit all saves through the update action, and `LinkedInEditConflictTest` keeps passing unchanged

Browser tests for PR 2's in-place controls: open with click and with Enter, save, Escape cancels,
the error stays open, the stage bar saves on click, and a phone opens no editor. Run them in WebKit too
(`--browser safari`). Screenshots in light, dark and mobile with agent-browser before each PR is
called done.

## Left to the builder

- How to pull one named component out of the resource form for a native field.
- The exception the update actions throw on a conflict, and how the action maps it to a notification.
- How the thin Alpine layer is registered (inline `x-data` in the entry wrapper, a Vite input, or an
  unbuilt `FilamentAsset` script).
- How the row swaps from the read entry to `inlineEditForm` (a view the decorator wraps around the
  entry, or a render hook), as long as the swap draws the resolved Filament component.
- The notification and status copy, in the existing lang files.
