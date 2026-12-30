---
paths:
  - 'packages/Chat/**'
  - 'tests/Feature/Chat/**'
  - 'tests/Browser/Chat/**'
  - 'tests/Evals/**'
---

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
  workspace invitation. `ProposalEntity::needsOwnApproval()` owns that list.
  `ProposalPlanService::approveAll()` skips such a step: it stays pending, shown in
  full, with its own button, and the keyboard shortcut never approves it.
  `SendEmailTool` takes one email per call, and `PendingAction::isEmailSend()` makes
  `approveStep()` refuse a batch of them. An invitation step may hold several
  addresses, and its button sends them all. `tests/Feature/Chat/EmailToolsTest.php`
  and `tests/Feature/Chat/InviteWorkspaceMemberToolTest.php` fail when approving the
  plan, or its shortcut, sends either.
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

## Chat always passes a resolved provider, so #[Provider] failover lists never run
AiModelResolver::resolve() returns one concrete provider, ChatController hands it to ProcessChatMessage, and the job calls $agent->stream(provider: ...). laravel/ai reads the #[Provider] attribute ONLY when the prompt's provider argument is null (Promptable::getProvidersAndModels), so a provider LIST on CrmAssistant would never fail over. To actually get provider failover, stream() has to receive the array - a product decision, because the fallback provider runs a different model.
Two related limits: StreamErrorException is not a FailoverableException, and StreamableAgentResponse::hasYielded() suppresses failover once any event reached the consumer, so a mid-stream failure cannot fail over either.
Provider failover therefore lives in the job, not the attribute. When resolution came from `auto` (resolve() tags it `source`), nothing has streamed yet, and transient retries are exhausted, ProcessChatMessage re-dispatches itself once against the next entry in `ModelRegistry::autoChain()` (failoverDepth bounds it to one hop). An EXPLICIT model pick never fails over to another model: users pay per-model credit multipliers, so a silent swap is worse than an error.

OpenRouter is a second route to the SAME OpenAI model, not another model, so an explicit pick takes it too and it does not count as the one hop. With `OPENROUTER_API_KEY` set, a turn that OpenAI fails before anything streams is sent again as `openai/<model>` at the first refusal, without the transient retries, and voice input does the same. `resolved['model']` keeps the catalog tag, so credits settle at the picked model's multiplier. `OpenRouterFallback::requestOptions()` pins the request to OpenAI, because the Security page says so: every new caller of the `openrouter` provider sends it. Web tools are off on this route, since OpenRouter searches through a company that page does not name. `OpenRouterFallbackTest` pins all of it.

## Anthropic prompt caching rides on providerOptions() overriding the request body
laravel/ai has no native prompt-cache API (still true on v1.0.0). CrmAssistant::anthropicCachedSystemBlocks() works only because Gateway\Anthropic\Concerns\BuildsTextRequests ends with array_merge($body, $providerOptions), so the returned 'system' array of content blocks replaces Anthropic's plain-string system prompt and carries the cache_control breakpoint. Tool schemas render before system in Anthropic's cache prefix, so the one breakpoint covers all of them plus the static instructions; per-turn context must stay in the second, uncached block.
If that merge order ever changes upstream nothing throws - turns just silently cost full price. tests/Feature/Chat/AnthropicPromptCachingTest.php asserts the built request body; keep it green on every laravel/ai upgrade. Also: since v1.0, `Usage::$inputTokens` INCLUDES cache reads and writes. `ai_credit_transactions.input_tokens` stores `uncachedInputTokens()`, so a cost figure priced off it understates the real prompt.

## A chained turn is one plan, grouped by turn_id
Proposals created in the same turn share `pending_actions.turn_id` and are presented
as one card (`ProposalPlanService::steps()`), approved by one click. A later step
references an earlier one with `$ref:<pending_action_id>` in place of a record id;
`PlanReferenceValidator` accepts it only backwards, in the same turn, pointing at a
still-pending single-record CREATE of the expected entity type, and
`PlanReferenceResolver` swaps it for the real id inside the approving transaction.
Rejecting a step cascade-cancels its dependents (`result_data.cancelled_by`), and
`approveAll` commits per step and stops at the first failure, a plan is a sequence
of real CRM writes, not a transaction.
A step whose `PendingAction::needsOwnApproval()` is true (an email send or a workspace
invitation) is never part of that one click: `approveAll` skips it, the footer counts
only what it will approve, and the step keeps its own Send button with every row shown.
A collapsed email row behind a bulk button once sent CC, BCC and bodies nobody had opened.
An invitation step may batch, because each row already shows its address and role: its
button sends every address still listed. An email send never batches
(`PendingAction::isEmailSend()`).
The dock re-docks on the WHOLE pending set (`syncActiveProposal` keys on a signature
of all pending ids): keying on the first id alone leaves the card rendering the plan
as it looked when only step one had streamed in.

## ProposalPayload is the only decoder for `pending_actions.action_data`
That column is a four-arm union of marker keys: a single create is the record itself,
a single update adds `_record_id`/`_model_class`, a single delete is `_record_ids`, and
any multi-record proposal is `_batch` + `records`. Read it through
`Support\ProposalPayload` (and `ProposalProgress` for `result_data.items`), never
re-derive `($data['_batch'] ?? false) === true` inline. Fifteen inline copies used to
disagree: the dock counted a malformed batch as one record while approval threw.
Reading is split by consequence on purpose. `recordAtOrEmpty()`/`displayAt()` are
lenient because they feed a render, where a throw blanks the dock; `batchRecords()`/
`batchRecordAt()`/`recordIds()` are strict because they feed a real CRM write, where a
silently emptied record creates a blank one.
The stored shape is frozen and the payload class only ever reads. Do not normalize on
write: replayed proposal tool results embed `action_data` verbatim (rewriting one
invalidates the Anthropic prompt-cache prefix from that turn on), and
`PendingActionService::createProposal` dedupes job retries by strict array equality
against rows already in the database.

## Deciding a proposal starts the next turn; it is not the user typing
`TurnContinuationService::resume()` runs from the dock (`ProposalCard::settleAfterResolution`)
and queues `ProcessChatMessage(origin: MessageOrigin::Resume)`. Without it the user had to type
"next" after every card just to hear what happened or to get the rest of a chained
request. Four invariants keep it bounded, and all four are load-bearing:
- It fires only from a human decision, never from a turn ending, so the loop cannot
  drive itself.
- It fires only when the conversation has NOTHING pending, and that is re-checked
  inside the job. `handle()` supersedes every pending proposal at the top, and a
  chained turn is briefly pending-free between two steps streaming in, so a
  dispatch-time check alone would cancel steps the user never saw. `WithoutOverlapping`
  delays the job, it does not un-fire it.
- `Cache::add("chat:continued:{turnId}")` makes it once per decided turn across tabs
  and double clicks. `CreditService::reserveCredit` is idempotent by key and cannot
  stand in for this.
- It costs a credit like any other turn. Out of credits means no resume, not a queued
  one, the user can still type.
The turn runs on a synthetic user message (the provider needs a final user turn). Who
authored a message is its `origin` column, owned by `MessageOrigin`. For a resume the
saved row is the outcome itself, `ResolvedActionText::resumeOpener()` built at dispatch
from the just-decided proposals ("REJECTED (nothing was written): delete ..."), because a
rejection stated only in the `<resolved_actions>` system block was reported as done in
three of five production turns (2026-09). The greeting row holds the enum's short
`opener()`. The instructions for either turn travel in a `<turn>` block of
`dynamicInstructions()`, so they are never stored or replayed. The job hands the
origin to the store through `Context::scope()`, and `SupersededAwareConversationStore`
writes it in the same insert as the row. "Typed by the user" is the `typed()` scope on
`AgentConversationMessage`, and "not synthetic" is `withoutSynthetic()`; the transcript
(`visibleTo()`) and conversation search read through the latter. A new reader that
filters user rows any other way is the bug this design removed: `sentBy()` once skipped
the filter and tagged users `has-ai-usage` who had only seen the greeting. The setup greeting
(`StartSetupGreeting`) uses the same mechanism with `MessageOrigin::Greeting`.
Prompt and UI follow from this: the assistant must never ask the user to say "continue"
or "next", and a decided proposal collapses to its receipt lines (pending shows every
value it will write, you may not approve what you were not shown).

## The sidebar chat list cannot repaint itself
`ChatSidebarNav` is mounted through a Filament render hook, so it is a Livewire
component nested inside `Filament\Livewire\Sidebar`. A nested component's own
re-render never reaches the DOM here: the server renders it and Livewire drops
the html, leaving whatever the page loaded with. Only the parent's render paints
it, which Filament exposes as the `refresh-sidebar` event. Everything that
changes the list therefore dispatches that: `send.js` on conversation creation,
`stream.js applyTitle()` when a generated title arrives, the row's rename, and
`ChatSidebarNav::deleteConversation`. The component itself listens to nothing;
`$listeners => '$refresh'` there is worse than dead, because a self-refresh
batched with the parent's refresh takes the parent's paint down with it.
Dispatch `refresh-sidebar` in its own tick when another Livewire event fires
alongside it (`setTimeout(..., 0)`).
Two traps behind this one. A row's title cannot be patched by hand: it lives in
an `x-if` template Alpine tears down while renaming, so the write lands on a
detached node and the stale title returns with the template. And the all-chats
panel is nested the same way and has the same defect, still unfixed: it shows
the list as of its last full page load.

## The dock lists every write; the footer decides exactly what is listed
Since 2026-11 (user-directed redesign, spec `docs/superpowers/specs/2026-11-06-rela-approvals-redesign-design.md`)
a proposal docks as a change list: one line per write showing every value it sets, and a
batch, standalone or inside a plan, lists every record. Paging one record at a time
(`prevItem`/`nextItem`, 2026-08) is gone. The invariant it protected still holds in its
other form: the footer never decides more than the card shows, and it counts what it will
write ("Approve 7 changes" counts records, never steps; `ProposalCard::approvableRecordCount()`).
In 2026 the footer decided one hidden record while the card listed every record, and a user
who clicked Discard to dismiss the card rejected a record the card reported as created.
- Leaving a write out is card state until Approve (`$leftOutSteps`, `$leftOutRows`), the same
  way `$excludedFields` is. `ProposalPlanService::approveAll()` rejects the left-out steps first
  (with their `cancelDependentsOf` cascade), then the left-out rows, then approves the rest, so a
  failure mid-plan never leaves a left-out step pending. Both properties are client-writable and
  `public mixed`; read them only through `cleanLeftOutSteps()` / `cleanLeftOutRows()`.
- A line whose `$ref` points at a left-out step goes with it and says so ("{Name} is left out,
  so this task is left out too"), with a Keep button that restores the left-out ancestor. A batch
  row a later step links to (`$ref:<id>#n`) has no leave-out control, because `dependencyIds()`
  drops the row index.
- The leave-out x is hover-revealed on `sm:`+ with opacity (never `invisible`, which drops it from
  the tab order) and always visible below `sm`: touch has no hover.
- Cmd/Ctrl+Enter runs only a primary that carries `data-proposal-shortcut`, which the card renders
  only when `primaryIsRisky()` is false: never a delete (`ProposalEntity::deletes()`), a plan holding
  a delete, an email send, an invitation or an overwrite. `createCurrentFromShortcut()` checks
  `primaryIsRisky()` again server side. A WebAccess Allow keeps the shortcut.
- An edit made to a record after an update proposal for it, on a field the proposal writes, is an
  overwrite. `ProposalConflictsQuery` reads it from the activity log (proposal `created_at` against
  each logged change's code), so nothing is stored at proposal time and `action_data` stays frozen.
  The line gets an amber notice naming who, the field, the value and the time
  (`ProposalConflictNotice`), the row strikes the current value instead of the one the proposal
  read, a single update's primary reads "Overwrite", and the shortcut goes.
  A left-out step, row or field writes nothing, so it overwrites nothing. The card keeps the
  activity ids it rendered in `$shownOverwrites`, and an approval that would overwrite an edit the
  card never showed is refused once, writing nothing, so the next render shows it.
  `tests/Feature/Chat/ProposalCardLifecycleTest.php` ("an edit made after the proposal").
- While a proposal is pending the message box is hidden and the dock sits where the input was
  (`_composer.blade.php`). The user decides before typing again. `tests/Browser/Chat/ProposalDockLockTest.php`.

## The x leaves a field out at approval time, never from action_data
Each excludable field row of a single-record card carries a leave-out x
(`ProposalCard::$excludedFields` via `toggleField`, applied by `PendingActionService::approve`/
`approveItem` via `sanitizedExclusions` + `withoutExcludedFields`). Plans and batch rows leave
out whole lines and rows, never single fields. Left-out codes are stripped from the write IN
MEMORY at execution; the stored action_data stays frozen (replay/prompt-cache contract). The list
is client-writable, so the SERVICE guard is the defense: payload markers and the entity's title
key are never excludable, delete excludes nothing. Exclusions reset on `setActive` so one
proposal's exclusions cannot leak onto the next. Audit truth: excluded codes persist in
`result_data.excluded` (single) or `result_data.items[i].excluded` (batch item), reach the model
via `excludedFieldEntries()` -> `<resolved_actions>` ("fields unchecked by the user, NOT
written"), and reach the receipt ("Updated {chip} · Amount (Name left out)"). Without the model
line it reports values it never set, the same defect class `skippedItemLabels()` exists to prevent.

## Duplicates are caught by the REAL field rules, which need the tenant bound
The card-level "Heads up: already proposed a moment ago" warning was removed
(user-directed, 2026-08). Duplicate values (a person email above all) are
rejected by the custom-attributes package's own unique rules running inside
`CustomAttributesRequestValidator` at proposal time. Never re-implement them as
bespoke lookups in a tool; they drift, and any escape hatch they offer is a
lie the real rule blocks later. Two load-bearing pieces:
- `ProcessChatMessage::handle()` runs the whole job inside
  `CurrentWorkspace::within()`, which binds the CRM workspace and the
  custom-attributes tenant and restores both. Without it the unique rules silently
  no-op in the queued job. That is the exact bug that let chat create
  duplicate emails while the panel form rejected them. Any new chat entry point that
  validates or writes custom attributes needs the same binding.
- `BaseWriteCreateTool` SKIPS a record that fails validation instead of
  aborting the call: the valid records still become one proposal, and
  `skipped_records` (+ `skipped_note`) in the tool result tell the model each
  skipped record and reason to relay to the user. All records failing returns
  a plain error listing every reason.

## A partially-skipped batch is stored Approved: never render that status raw
`finalizeBatchIfComplete` marks the row Approved when ANY item was created, so
`pending_actions.status` cannot describe a mixed outcome. Two readers must derive
from `result_data.items` instead:
- the transcript receipt, via `Support\ProposalReceipts` (server side: `outcome`, `excluded`,
  `moved_to`, `resolved_at` per action and per item), never `action.status`;
- the model's `<resolved_actions>` block, via `PendingActionService::
  skippedItemLabels()` -> `CrmAssistant::resolvedBlock()`, which names each skipped
  record as "skipped by the user, NOT created".
Without the second one the assistant reads "approved" plus the proposal's full
record list and tells the user every record was created, including the ones they
declined. Both are asserted (`BatchCreateApprovalTest`, `BatchResolvedActionsTest`).

## The table's paint budget is client-only: the model can never state a row count
`BaseReadListTool` stopped slicing server-side, so `display_block.rows` carries the
WHOLE page the model read. The trim moved to `RECORDS_TABLE_COLLAPSE_ROWS` in
`transcript.js`, which paints the first 10 until the user clicks "Show all N rows".
That constant is never sent to the model and has no payload field, so the only
numbers the model can state truthfully are `total` and `has_more`; ANY row count it
writes is unverifiable and routinely wrong (a 25-row page paints 10).
CrmAssistant rule 10 therefore bans row counts outright. The ban leaked once because
it did not cover the case where the USER names the number first: "show me 25
companies" produced "here are the first 25 of your 56" above a table reading
"Showing 10 of 56". Rule 10 now spells that case out and gives the sentence to write
instead ("the first page of 56"), asserted in `CrmAssistantInstructionsTest`.
Two consequences for future work: never add a prompt rule that asks the model to
state how many rows the user can see, and if a payload field is ever wanted for it,
it must be the SERVER telling the model the paint budget, not the model guessing.
Prompt constraints are probabilistic: this narrows the tail, it does not close it.

## Never put a sampling attribute on an agent
Anthropic removed `temperature`, `top_p` and `top_k` on Opus 4.7 and every model
released after it (Opus 4.8/5, Sonnet 5, Fable 5). A request carrying one is rejected
with a flat 400 and the body `` `temperature` is deprecated for this model ``. Sonnet
4.6 and earlier still accept them, which is what makes this bite so unevenly:
`#[Temperature(0.3)]` on `CrmAssistant` broke 100% of Opus 4.7 turns in production
(Sentry RELATICLE-CRM-6D) while Sonnet, the auto-chain default, kept working, so it
surfaced only when a Pro user picked Opus by hand. An explicit model pick never fails
over, so those users just saw "The assistant encountered an error" on every retry.
The replacement dial is `output_config.effort` (low/medium/high/xhigh/max), sent from
`CrmAssistant::anthropicEffort()` via `providerOptions()` and configured by
`chat.anthropic_effort`. It matters more than temperature did: from Opus 5 onward
thinking is on by default, so a turn spends output tokens before writing a word.
An unrecognised value sends nothing rather than forwarding the typo to the provider.
`AnthropicPromptCachingTest` asserts the built body carries no sampling key; keep that
green, and never put `#[Temperature]`/`#[TopP]` on any agent. OpenAI's reasoning models
reject them too: `ConversationTitler` and `NextStepSuggester` run on the cheapest model of
the provider that served the turn, and `gpt-5.6-luna` answered their `temperature` with a 400.
Both jobs swallow errors, so GPT turns silently lost their titles and next steps until #837.
`ConversationTitleGenerationTest` and `NextStepSuggestionTest` fake OpenAI rejecting the key.

## Retiring a model id silently re-prices it at 1x
`ModelRegistry::multiplierFor()` matches on the `model` string and returns 1.0 when
nothing matches, so deleting an entry outright re-prices every settlement that still
names it. Disable the entry instead of deleting it: a disabled entry keeps its
multiplier and its price, stays out of the picker and out of Auto, and keeps
`AiSpendStatsWidget` able to price historical `ai_credit_transactions`. The catalog is
runtime-editable now, so treat the fail-open default as a live hazard: a typo'd `model`
would undercharge every turn on that entry, silently.

## One catalog list: cloud in settings, self-hosted in env, capabilities probed
`chat.models` is the whole catalog. Each entry carries its own Auto membership (`auto`
plus list order), its own price (`input_per_mtok`/`output_per_mtok`) and its own
`capabilities`. There is no `chat.auto_chain` and no `chat.model_costs`; folding them in
is what makes a dangling Auto id and an unpriced model impossible rather than unlikely.
Edited from the sysadmin panel at /sysadmin/ai-models, seeded from `config/chat.php`.

- **Self-hosted models are never stored.** `ModelRegistry::customFromConfig()` builds
  them from `OLLAMA_MODEL` and `SELF_HOSTED_AI_*` on every read, so `.env` stays their
  only source and an operator does not need the panel. They are also appended to
  `autoChain()`, because that tail is what makes Auto work on an install with no cloud
  keys at all.
- **`supports_tools` and `write_guard` are measured, never typed.** `ModelProbe` sends
  one real step carrying the full CrmAssistant surface and reports what the provider
  accepted. An unprobed or rejected entry gets `prompt`, never `api`: claiming the API
  refuses parallel tool calls when it may not is the unsafe direction.
- **`models[].model` is the entry's id**, not just the tag sent to the provider: it is what
  the picker stores in `localStorage['chat:model']`, what `?model=` carries, and what
  `ai_credit_transactions.model` already records. So it is unique across the catalog
  (`distinct()` on the panel's Select, and `ratesFor()` would otherwise let a retired row
  price an active one), and retagging a row makes it a different model. Every user who
  had picked the old tag silently lands back on Auto, which the client does by sanitizing
  its stored pick against the live options. That is the accepted cost of having no
  operator-typed id to mistype or rename; add a succession pointer if it ever stops being
  acceptable. `users.ai_preferences['default_model']` is read by `AiModelResolver` but has
  never been written by any code path. Check before assuming a preference is stored.
- A disabled entry stays only so `AiSpendStatsWidget` can price historical
  `ai_credit_transactions` rows that still name its model. `ModelRegistry::ratesFor()`
  therefore reads disabled entries too, while `all()` skips them.
- The settings push must stay the first line of `ChatServiceProvider::boot()`
  (`ModelRegistry` is a singleton that reads config once), wrapped in `rescue()` (the
  table does not exist on a fresh install's first migrate), and a save must dispatch
  `queue:restart` or a worker keeps serving the catalog it booted with.

## A field missing from a repeater schema is dropped on save
The catalog's credits and prices are edited through a per-row gear modal
(`extraItemActions`) rather than as table columns, but they must still be declared in
the repeater's schema as `Hidden::make()`. Filament builds state from the schema, so a
key that is only in the stored array and not in the schema silently disappears the next
time the form is saved, taking every price on every model with it in one click. Filament renders
`Hidden` components inside a table repeater without giving them a column, which is
exactly what makes this work. `ManageAiSettingsTest` pins it; do not "tidy away" those
three Hidden fields.

## A Filament Select bound to live provider options must merge the current value
`ManageAiSettings::modelOptions()` adds the entry's stored model to the option list. A
Select silently drops a value that is not among its options, so without the merge every
entry goes invalid the moment a provider is unreachable or its key is absent on this
install. That is exactly what happened the first time this page was built. The same
page must also coerce form state to primitives before writing (`normalizeModels()`): a
Select bound to an enum hands back a `Plan` instance, and pint's `strict_comparison`
fixer will rewrite any `==` you reach for, so cast instead of compare.

## spatie/laravel-settings cannot parse the docblocks PHPStan wants
It resolves each property's `@var` through phpdocumentor/type-resolver, which throws
`Unexpected token "", expected '>'` on an `array{...}` shape and
`CouldNotResolveDocblockType: mixed` on an `array<string, mixed>` leaf. PHPStan level 7
meanwhile demands an iterable value type. Use `@phpstan-var` on settings properties:
PHPStan reads it, phpdocumentor does not see a `@var` tag at all, and both are happy.

## A Filament Select bound to an enum returns the enum, not its value
`Select::make('min_plan')->options(Plan::class)` puts a `Plan` instance in form state.
Written straight into the settings row it JSON-encodes as an object and then throws
`Plan::from(): Argument #1 must be of type string, App\Enums\Plan given` inside
`ModelDescriptor::fromConfig()`, which type-hints the primitives a PHP config file used
to supply. `ManageAiSettings::normalizeModels()` coerces at that one write boundary;
a test that fills the form with plain strings does NOT cover this path, so exercise it
through the panel.

## ModelProbe must run the assistant's own generation options
The probe (`ModelProbe` + `ModelProbeAgent`) sends one real step carrying CrmAssistant's
full surface so the provider can reject it before a bad model reaches the catalog. The
trap: `TextGenerationOptions::forAgent()` reflects the agent that RUNS the prompt, so the
first version delegated instructions, tools and providerOptions but not sampling
parameters, so it passed with `#[Temperature(0.3)]` reintroduced. It did not catch the
bug it was built for. `ModelProbeAgent::temperature()`/`topP()` now delegate. Verified by
reintroducing the attribute and watching the probe go red; keep that property.
`tool_choice: none` rides on the `#[ToolChoice]` attribute rather than `providerOptions()`
because the gateway array_merges providerOptions last and would overwrite the guard, and
because the attribute lets each gateway map "none" to its own spelling.
Only NEW `(provider, model)` pairings are probed. Verifying the whole catalog on every
save would let one provider with a stale key block edits to unrelated rows.

## Register every package settings class in config/settings.php
spatie/laravel-settings auto-discovers `app_path('Settings')` only, and every settings
class here lives in `packages/<Name>/src/Settings`. An unregistered one still WORKS,
because the container autowires the concrete class and `Settings::__get()` loads it
lazily, so nothing fails loudly and the omission survives review. What it costs: no `scoped`
binding, so every `resolve()` is a fresh instance and its own query (three per
`ManageAiSettings::save()`), and `SETTINGS_CACHE_ENABLED` can never reach the class
while `ChatServiceProvider::boot()` reads it on every request, job and command.
`config/settings.php` overrides only the `settings` key; `mergeConfigFrom` keeps the
package's `migrations_paths`, `default_repository` and the rest as the base, so do not
copy the whole vendor file in. `ChatCatalogShapeTest` pins the registration.

## available() is "servable here", offered() is "what the product sells"
`ModelRegistry::available()` requires `filled(ai.providers.<p>.key)`, so it answers a
question about THIS INSTALL. The public `/pricing` and `/ai` pages must never route
their model lists through it: the derived strings interpolate into sentences, so a key
that is absent or rotated renders "Every plan can use  and any self-hosted model you
connect yourself" and "1x for ; 1.5x for ; 3x for )" on a public page. The whole test
suite is blind to it because `phpunit.xml` sets a fake key for every provider. Use
`offered()` there (enabled, tool-capable, non-self-hosted, key-independent), which
still cannot name a model `AiModelResolver::pick()` would refuse. `PricingPageTest`
pins it with the keys nulled.

## Never cache what you failed to learn
`ProviderModelCatalog` caches only a non-empty listing; `ModelProbe` caches only a pass.
An empty list or a rejection is what we could not learn, not what the provider offers,
and a 24h `Cache::remember` over a vendor's bad minute blanks the model picker for a day.

## composer test scripts need disableProcessTimeout
Composer kills a script at 300s by default. `test:pest` had the guard and its siblings
did not, so `composer test:pest:full` started aborting on the clock rather than on a
test once the suite crossed five minutes.
Every script that can run the whole suite or a slow subset now carries it. Add it to any
new one.

## Conversation storage on laravel/ai 1.0: steps, not tool columns
Since v1.0 an assistant row stores its turn in `steps` (one entry per model round trip, each tool
result on its call) plus a `status` column. The SDK replays an assistant row ONLY from `steps[].content`,
never from `content`, so a raw-inserted assistant row with `steps = '[]'` is invisible to the model.
Write raw rows through `StoredSteps::text()` (the failure note, the import handoff) and read tool
results through `StoredSteps::toolResults()`. `ProcessChatMessageFailureTest` and
`ChatAttachmentSendTest` assert both replays.
v1 also records a failed turn itself; `SupersededAwareConversationStore::storeAssistantMessage()` opts
out, because `ProcessChatMessage` owns a dead turn (retry, failover, failure note). Keeping both
duplicated the user message on retry and hid the note.
Credits settle on the model the job requested (`$this->resolved['model']`), never `meta->model`: v1
overwrites it with the provider's own id, and a dated snapshot misses the multiplier lookup and bills
1.0x. `ProcessChatMessageSettlementTest` pins it.

## The websocket is the fast path, never the only one
A turn must end on screen with no websocket at all. Self-hosted installs ran for months with no
Reverb container, and the chat sat on "Thinking..." over a reply that was already saved (#955).
Once the server has registered a turn (`TurnPresence`), `watchTurn()` in `stream.js` asks
`GET /chat/conversations/{id}/turn` every `turnPollMs` of stream silence, and `settleFromServer()`
ends the turn from the database when the marker is gone. The 125 second watchdog asks the same route
first and keeps waiting while the turn is in flight, so a slow or retried job never shows a false
timeout. `TurnPresence`'s TTL ends a turn whose worker died. Every way a turn starts calls `watchTurn()`
after the server confirmed it: the send response, a reload mid-turn, and `chat:resuming`. Asking
earlier reads "not running" for a turn that has not begun.
`applyPersisted()` adopts the latest assistant row only when no other bubble shows it. A turn that
ends before the model answers (paused, could not start) persists nothing, so the latest row
is then the previous turn's reply. Stop ends the run before its next step, through the SDK's `Stop`
middleware on `CrmAssistant`. The step in flight finishes and is saved, so a proposal it makes keeps
its card. `TurnPresence::requestStop()` marks the turn that is running, never the
conversation, so a late Stop cannot cut the next reply. `cancelStream()` waits for its own send first,
because the server knows no turn before that. `ChatCancellationTest` and `StopReplyTest` fail when
either changes. A job that fails persists its own failure note
(`ProcessChatMessage::persistFailedTurn()`), and the poll shows that note as the reply, with no
Retry button. Next steps arrive by broadcast only, so without a websocket they show after a reload.
The marker lives in the cache, so web and workers must share one store. The Docker image defaults
`CACHE_STORE` to redis for that reason. `tests/Browser/Chat/StreamWithoutWebsocketTest.php` is the gate.
The Echo client is Filament's own: `config/filament.php` `broadcasting.echo` is rendered per request,
so nothing about the websocket address is baked into the built bundle. Never read `import.meta.env`
for it: the published image is built once and runs on every host.

## Receipts carry no colour; ProposalOutcome owns their words and icons
A decided proposal renders as "Applied N changes · {when}" over one check line per write, each
with its record chip, or one grey settled line ("discarded", "expired", "replaced by a newer
proposal") with "Propose again" on the latest group only. Status dots are gone (founder,
2026-11-06): icon shape and words carry the outcome, and `ProposalOutcome` owns both, including
the mixed-group rule (`forGroup()`) and the client-only transitions (`forClient()`'s local map
for expired and superseded). JS never re-derives an outcome; it reads `action.outcome` from
`ProposalReceipts`, which groups by `turn_id` on reload exactly as `ProposalPlanService::steps()`
does live. A row decision broadcasts only its step's receipt; a finalizing step broadcasts the
plan. `tests/Browser/Chat/PlanCardTest.php` fails a receipt that renders a coloured dot.
