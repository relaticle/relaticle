# Chat

## Verifying chat changes

Chat features MUST be verified against the production-shaped stack before being
reported done: Horizon running, `QUEUE_CONNECTION=redis` (not sync), Reverb up,
and the full loop walked in a real browser (send → stream → proposal card →
approve/reject). Sync-queue testing masks exactly the bug class that reaches
production: message ordering, approval races, duplicate proposals.

- When a production chat transcript is given as a bug report, enumerate every
  defective turn as a separate defect (ordering, duplicate/stale proposal cards,
  rate-limit UX, wrong success messages), reproduce each locally, and track them
  as a checklist. Never fix only the most visible one.
- When one chat tool has a bug, sweep its sibling Create/Update/Delete tools for
  the same class of bug before closing.

## Tool design

- Prefer giving the agent a tool (e.g. `ListWorkspaceMembersTool`) over injecting
  tenant data into the system prompt. Add prompt-context injection only when a
  tool round-trip is demonstrably too costly.
- Every write tool takes batch input: `records[]` on create and update,
  `ids[]` on delete. One call → one `PendingAction`; a multi-record proposal is
  a `_batch` the dock resolves per item. Do not add scalar-only tools.
- A request needing several writes is ONE turn: the assistant chains the write
  tools and links them with `$ref:<pending_action_id>` where a record it just
  proposed would go. Proposals sharing a `turn_id` are one plan, presented as a
  single card and approved once (`ProposalPlanService`). A new foreign key on a
  write tool must be listed in `ownedForeignKeys()`/`ownedForeignKeyLists()`, or
  it will accept neither reference validation nor ownership checks.
- A write that leaves the workspace is approved on its own: an email send and a
  workspace invitation. `ProposalEntity::needsOwnApproval()` owns that list. A sequence
  enrollment joins it when its run would send email with nobody approving it again:
  `SequenceDisplay` marks that proposal `sends_alone`, and `PendingAction::needsOwnApproval()`
  reads the mark, so ask the proposal and never the entity alone.
  `ProposalPlanService::approveAll()` skips such a step: it stays pending, shown in
  full, with its own button, and the keyboard shortcut never approves it.
  `SendEmailTool` takes one email per call, and `PendingAction::isEmailSend()` makes
  `approveStep()` refuse a batch of them. An invitation step may hold several
  addresses, and its button sends them all. `tests/Feature/Chat/EmailToolsTest.php`
  and `tests/Feature/Chat/InviteWorkspaceMemberToolTest.php` fail when approving the
  plan, or its shortcut, sends either. `tests/Feature/Sequences/DeliveryBouncesTest.php`
  fails when it starts such an enrollment.
- `Relaticle\Chat\Enums\ProposalEntity` owns every fact that follows from what a proposal
  writes: its title key, its core fields, its verbs, and whether it is approved on its own.
  `PendingAction::entity_type` is cast to it. A new kind of proposal is a new case, and every
  `match` in the enum lists each case with no `default`, so PHPStan fails a case that a
  fact forgot. Strings remain only where another vocabulary starts: the custom-attributes
  bridge, `RecordReferenceResolver`, and payloads sent to the browser or the model.
- Resolve a reference only at approval time (`PlanReferenceResolver`), never at
  proposal time, and never let a `$ref` fall out of a card's display: a plan card
  that hides the link being approved is the failure this design exists to
  prevent (`RecordNameResolver` renders it as "Name (step N)").
- Read tools take `lookup: true` to skip the `display_block`; the prompt tells
  the model to use it (or `SearchCrmTool`) when it only needs ids, or when it
  re-reads records already shown in the conversation to judge them. A message
  that asks to see records renders them, even ones shown before: 5 of 7 repeated
  tables in production answered such a message, so the app never suppresses a
  repeat. The `investigate` case in `tests/Evals/Rela/ReadsTest.php` fails a
  re-read that renders the same table again. Every read result without the flag
  renders, so a new read tool must either emit a block or be named in the
  prompt's no-block list.
- A new list tool needs `availableIncludes()` (copy its sibling `Get*Tool`'s
  allowlist) or the prompt's related-records rule has nothing to call for it.
- Replayed proposal tool results are NEVER rewritten: mutating an earlier
  message invalidates the Anthropic prompt-cache prefix from that turn on.
  Decided status travels in `<resolved_actions>`, re-queried per turn, and in the
  resume opener row the decision appends (`ResolvedActionText` owns both texts);
  auto-cancelled status in `<superseded_proposals>`. Never label a proposal by
  its card heading.
- A field reachable in the Filament form must be settable from chat; the
  assistant answering "that field isn't supported" is a bug, not a limitation
  to document.
- Every tool registered on `CrmAssistant` needs a label in the `toolLabels` map
  (`packages/Chat/resources/views/livewire/chat/chat-interface.blade.php`), or the
  streaming shimmer falls back to "Running <tool name>…" and leaks the identifier.
  `tests/Browser/Chat/LoadingShimmerTest.php` is the gate. Run that one file after
  registering a tool: `php artisan test tests/Browser/Chat/LoadingShimmerTest.php`.
- A tool whose action works on the workspace rather than on records (`RemoveSampleDataTool`
  is the precedent) does not fit the per-record proposal pipeline: `executeDelete()` resolves
  models from `_record_ids`/`_model_class`. Such a tool carries neither marker, is branched
  explicitly in `PendingActionService::executeDelete()`, and its action must be listed in
  `ALLOWED_ACTION_CLASSES`. Re-check the actor's authority inside the action: `ProposalOwnership`
  only proves the proposal belongs to the approver's workspace, not that they may run it.
- Deleting a record never cascades to the records linked to it. An assistant that says it
  does is wrong, and a removal that must span entities needs its own tool rather than one
  entity's delete standing in for the rest.

## Chat tools + custom attributes

Chat tools (`packages/Chat/src/Tools/*/Create*Tool.php` and `Update*Tool.php`) automatically support **every** active custom attribute for their entity. Adding a new field to `app/Enums/CustomAttributes/*Field.php` (or via the Custom Attributes admin UI) is enough. Do NOT add per-field schema slots, value coercion, or display rows to the chat tool. The bridge services in `packages/Chat/src/Services/Tools/` handle:

- Inlining a per-tenant `custom_attributes` schema description so the LLM knows the valid codes and option labels.
- Translating option labels back to option IDs at validation time.
- Formatting the proposal-card "old → new" diff per field type.

If you need a custom attribute to be **un-settable** from chat, mark it `active=false` on the `custom_attributes` row, or add a tool-side allowlist filter inside `CustomAttributesSchemaDescriber`. Don't reach for hand-rolled per-field code.
