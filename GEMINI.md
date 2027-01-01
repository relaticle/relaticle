<laravel-boost-guidelines>
=== .ai/relaticle/architecture rules ===

# Architecture

Relaticle is a modular monolith: the CRM core lives in `app/`, and self-contained
subsystems live in `packages/<Name>/` with the `Relaticle\<Name>` namespace
(autoloaded from `packages/<Name>/src` via the root composer.json). Packages have
no composer.json of their own. Service providers are registered in
`bootstrap/providers.php`.

| Location | Owns |
|---|---|
| `app/` | CRM domain: models, actions, the routes of the app (`routes/app.php`), API, MCP server |
| `app/Domain/<Area>` | What the business does for the React app: actions, data objects, queries. It knows no page, request or session |
| `app/Web/<Area>` | What the React pages ask for and show: controllers, form requests, presenters, view models |
| `packages/Chat` | AI assistant (agents, chat tools, credit system, streaming) |
| `packages/SystemAdmin` | Internal admin panel, the only Filament panel |
| `packages/ImportWizard` | CSV import flows |
| `packages/Documentation` | Docs and help content, `DocsRepository`, the search index the assistant reads, `DocUrl`, the OpenAPI spec routes |
| `packages/OnboardSeed` | Demo/onboarding data seeding |
| `packages/EmailIntegration` | Email + calendar sync (Gmail/Microsoft Graph), sharing, privacy |
| `packages/Enrichment` | Automatic lookups that fill people and companies from outside providers, the fixed set of enriched attributes, AI autofill, usage limits and opt-outs. `Entitlements::enrichmentAllowance()` gates it, and it never uses Chat or Cloud |
| `packages/CustomAttributes` | The custom attribute engine: field types, definitions, stored values and the record types that carry them (`entities` in `config/custom-attributes.php`). It draws nothing and never uses `App` |
| `packages/Cloud` | The hosted business behind relaticle.com: billing, the business half of the sysadmin panel, the marketing site, the docs and help website, the blog. Proprietary, absent from self-hosted builds |

Create a new package only for a genuinely separable subsystem with its own panel,
routes, or lifecycle. A new CRM entity is not one of those; it goes in `app/`. Package
anatomy mirrors a Laravel app: `src/`, `config/`, `routes/`, `resources/`,
`database/`.

## Module boundaries (enforced by tests/Arch/ArchTest.php)

- `App` must not depend on `Relaticle\SystemAdmin`; `Relaticle\SystemAdmin` may
  only reach back into `App\Models`, `App\Enums`, `App\Rules`
- `packages/EmailIntegration` owns its controllers, jobs, policies, views, config and
  timeline entries. `App\Http`, `App\Jobs`, `App\Policies`, `App\ActivityLog` and
  `App\Console` must not use it. The app reaches it only from `app/Web`, models,
  onboarding, the service providers and the MCP email tools in `app/Mcp/Tools/Email`, and
  anything it exposes to them checks the feature flag
- `Relaticle\CustomAttributes` never uses `App`, and `tests/Arch/ArchTest.php` fails it when it does. The app
  extends it: subclass models, register field types, configure it in `config/custom-attributes.php`
- Never use the `Relaticle\CustomAttributes` models directly. Use the `App\Models\CustomAttribute*`
  subclasses (runtime model swapping is configured in `AppServiceProvider`)
- PHPStan analyses `packages/CustomAttributes`. The findings it carried in from the old package sit in
  `phpstan-baseline.neon`, and that file only shrinks: fix a finding and regenerate it, never add
  one. Its translations live in its own `resources/lang`, under the `custom-attributes::` namespace
- `packages/SystemAdmin` is excluded from PHPStan. When adding or removing enum
  cases, manually sweep SystemAdmin for `match` expressions over that enum (this
  exclusion already caused a production `UnhandledMatchError`)
- `app/Queries` holds the filter and sort language every list surface shares, laid out
  like spatie/laravel-query-builder's own `src/`. A class that implements Spatie's `Filter`
  lives in `app/Queries/Filters`, and a `Sort` in `app/Queries/Sorts`. Shared traits go in
  `app/Queries/Concerns`, and registries sit at the root. `app/Queries` never uses a
  transport: `App\Mcp`, `App\Http`, `App\Web`, `App\Filament`, `App\Scribe` or
  `Relaticle\Chat`. Enums stay in `app/Enums`, because the Pest Laravel preset fails one
  anywhere else. `.ai/rules/queries.md` holds the rules for extending it

## The cloud package

`packages/Cloud` is the hosted business behind relaticle.com: billing behaviour and UI, the
business half of the sysadmin panel (Overview, revenue, subscriptions, AI credits, trial and
managed-plan actions), the marketing site, the docs and help website, and the blog: its pages,
its authoring in the sysadmin panel and its `blog:mcp` command. Its own `LICENSE` allows
development and testing use, and production use only under an agreement. The root `LICENSE` stays
the verbatim AGPL text, so GitHub still detects the repository as AGPL-3.0, and the README names the
split. Plausible keeps its proprietary directory the same way. The self-hosted build is this
repository without it.

- Core never references it. `tests/Arch/ArchTest.php` fails a core layer that uses
  `Relaticle\Cloud`. The `ConventionsTest` check "keeps the cloud package out of core code,
  config, routes, views and lang" fails a core file that names it or its `cloud::` view and lang
  namespace. `bootstrap/providers.php` holds the one allowed mention: a `class_exists` check that
  loads `CloudServiceProvider` only when the class exists and `config('relaticle.cloud')` is on
- Cloud is off unless `RELATICLE_CLOUD=true`. relaticle.com sets it, and so do `.env.ci`, both
  phpunit files and a developer's `.env`. A self-hosted install never sets it. The Docker image
  also leaves the code out, because `.dockerignore` excludes `/packages/Cloud`. A git clone keeps
  the directory, and the unset switch keeps the provider out of `bootstrap/providers.php` and the
  package's entries out of `vite.config.js`. `packages/Cloud/tests/Feature/CloudProviderTest.php`
  pins the provider half. The `Self-hosted Build` job in `.github/workflows/ci.yml` boots once with
  the switch unset, then deletes the directory, rebuilds the autoload and runs Arch and Smoke. A
  push to main runs Feature there too. A core class, view or route that needs Cloud fails that job,
  on the pull request when Arch or Smoke reaches it, and otherwise on main after the merge
- Core asks Cloud through two contracts and keeps a self-hosted default for each:
  `App\Contracts\Entitlements` (`SelfHostedEntitlements`) and `App\Contracts\Billing` (`NoBilling`).
  `CloudServiceProvider` binds Cloud's implementation only while the billing flag is on.
  `packages/Cloud/tests/Feature/CloudProviderTest.php` fails when either binding changes. What
  core needs from billing becomes a method on `Billing`
- Cloud reaches SystemAdmin through `CloudAdminPlugin`, which a `Panel::configureUsing` adds to the
  `sysadmin` panel. The plugin adds pages, resources, widgets and the admin theme. Its `register(Panel)`
  calls `Relaticle\SystemAdmin\Support\Extensions` for Workspace actions and relation managers, and
  `tests/Feature/SystemAdmin/WorkspaceResourceTest.php` pins those
- Cloud reaches the app through `packages/Cloud/routes/app.php`, which `CloudServiceProvider` loads with
  `App\Support\AppRoutes` for the Billing page, and through `config('relaticle.theme')`, which names the
  stylesheet with the classes of that page
- Register actions and relation managers from a provider's or plugin's `register()`, never `boot()`,
  because the panel turns relation managers into Livewire components when it registers. No test reads
  for that
- A command Cloud owns is scheduled from `CloudServiceProvider`, never `bootstrap/app.php`. The
  self-hosted build has no such class to schedule
- Cloud is analysed by PHPStan, unlike SystemAdmin, and its Filament and Http namespaces
  sit under `EloquentWriteOutsideActionRule`. A literal that PHPStan's i18n rules guard goes in a
  `__('cloud::...')` key
- relaticle.com answers the daily update check of every self-hosted install at
  `POST /self-hosted/update-check` (`packages/Cloud/routes/self-hosted.php`). The path and the reply
  keys `latest_version` and `minimum_safe_version` are a contract with installs already in the
  field, so they never change. The check carries only the instance ID and the version, and stores
  no IP address. Usage counts were rejected because they describe the operator's business.
  `UpdateCheckEndpointTest` fails when a reply key changes. No test pins the path, so a reviewer
  reads for it

## Enrichment

A member meets enrichment only in the values it writes. It has no page, no record action, no
REST endpoint, no MCP tool and no Rela tool. `LinkedInEnrichmentTest` ("offers no enrichment
page, action, route or tool") fails when one comes back.

- Lookups run on their own. `EnrichmentServiceProvider` queues every created person and company,
  mailbox-synced ones included, and `EnrichImportedRecords` queues an import's records once their
  values are saved. Sample records are skipped. `AutomaticEnrichmentTest` pins each source
- `enrichment:refresh` looks a matched record up again after `Enrichment::REFRESH_MONTHS` (6). It
  overwrites only a value that still holds what enrichment wrote, and never creates a company.
  `AutomaticEnrichmentTest` fails a refresh that touches an edited or cleared value
- The enriched attributes are the fixed set in the `EnrichedAttribute` enum.
  `CreateEnrichedAttributes` creates them `system_defined`, so they cannot be deleted, renamed or
  switched off, and only in a workspace whose allowance is above 0. `EnrichedAttributesTest` fails
  either. A new enriched attribute is a new case, never a setting
- AI autofill has the four `AutofillType` cases. A run reserves its credits through
  `App\Contracts\AiCredits` before it queues. Chat binds that contract, and core's default charges
  nothing. `AttributeAutofillTest` fails a price, a hold or a refund that changes.
  `ReleaseOrphanedReservationsCommand` refunds `reserve-autofill-*` holds older than 24 hours that
  have no queued or running attempt in `enrichments` (`CreditReservationLedgerTest`). Multi-attribute
  autofill runs continue past unaffordable attributes so cheaper attributes still run when the
  remaining balance fits them (`AttributeAutofillTest`)
- A write stamps its value `WriteSource::Enrichment` or `WriteSource::Ai`, and the edit history
  names the actor from it. A member's clear sets `custom_attribute_values.cleared_at`, and neither
  writer fills a cleared value. `EditHistoryTest` and `EnrichedAttributesTest` fail when a clear
  loses its stamp or a cleared value comes back

## Workspace scope (fails closed)

Company, People, Opportunity, Task and Note carry `App\Models\Scopes\WorkspaceScope`. With no
workspace bound in `App\Support\CurrentWorkspace` the scope returns no rows. It never reads
every workspace. `tests/Feature/Models/Scopes/WorkspaceScopeTest.php` fails when that changes.

`CustomAttribute`, `CustomAttributeOption` and `CustomAttributeValue` carry the package's `TenantScope`, which
fails closed the same way. It reads a tenant set with `TenantContextService::setTenantId()` first,
then the bound `CurrentWorkspace`. Their relations (`options`,
`customAttribute`, `values`, `customAttributeValues`) drop the scope, because the foreign key already pins
the workspace, and a record saves against its own workspace's definitions
(`CustomAttributes::resolveEntityTenantUsing` in `AppServiceProvider`). Save and restore a tenant with `TenantContextService::explicitTenantId()`, never the
resolved `getCurrentTenantId()`, or the restore pins the fallback for the rest of the request.

| The code runs | The workspace comes from |
|---|---|
| in a page of the app (`routes/app.php`) | `OpenWorkspace`: the workspace the address names, or 404 for a workspace of others |
| in any other signed-in web request | `BindCurrentWorkspaceListener`: the signed-in user's workspace |
| in an API or MCP request | `SetApiWorkspaceContext`, from the token |
| in a job dispatched while a workspace is bound | Laravel `Context`, which carries the id into the job |
| in a job, command or webhook that starts unbound | `CurrentWorkspace::within($workspace, fn () => ...)`, which also sets the custom-attributes tenant |
| in the system admin panel | the `workspaces.across` middleware, which reads across workspaces |

- A reader that already filters by an explicit workspace id removes the scope and keeps its own
  filter: `->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $id)`. The filter
  is the tenant guard, so it never depends on what happens to be bound. `TenantFkValidator` and
  `ListsEntity` are the working examples
- Reading across workspaces lives in memory only and never enters `Context`, so a job
  dispatched from the system admin panel starts unbound. A bound workspace always wins over it
- Filament builds its own queries for relationship selects, relationship filters and column
  eager loads. Removing the scope in `getEloquentQuery()` does not reach them, which is why the
  system admin panel uses the middleware and no per-resource override
- Livewire matches persistent middleware by class. `AppServiceProvider` registers
  `ReadAcrossWorkspaces`, because the alias alone skips every update request.
  `tests/Feature/SystemAdmin/SystemAdminPanelProviderTest.php` fails without it
- A job that calls `auth()->setUser()`, as Filament's `ExportCsv` does, fires `Authenticated`.
  `BindCurrentWorkspaceListener` then binds the user's stored workspace over the one `Context`
  carried, and every job dispatched from there inherits it. A job that must act in its record's
  workspace declares `App\Support\Workspaces\BindWorkspace` as middleware with the record's own
  `workspace_id`, as `App\Jobs\CompleteExport` does.
  `tests/Feature/Exports/ExportDownloadTest.php` fails when the export notice lands
  in the other workspace

## The React app (Laravel Beyond CRUD)

The customer app is React and Inertia. Its pages are plain Laravel routes in `routes/app.php`, named
`app.*`, and nothing in it is Filament, Livewire or Blade. Every class of a screen goes in
`app/Domain/<Area>` or `app/Web/<Area>`, split the way Laravel Beyond CRUD splits domain and
application code. `.ai/rules/beyond-crud.md` holds the rules, and `tests/Arch/BeyondCrudTest.php` fails
when one is broken. Models, enums and the actions the other surfaces share keep their place until a
change rewrites them.

Three things of Filament stay outside the sysadmin panel: the contracts our enums implement
(`HasLabel`, `HasColor`, `HasIcon`), the CSV exporters in `app/Filament/Exports`, and its notification
class as the format of a bell row.

## Actions (business operations)

An action is one business operation: a class that takes input, does something, and gives
output. Most are writes. Write operations (create, update, delete) that reach the domain from
a transport surface go through action classes in `app/Actions/<Domain>/`, or in
`app/Domain/<Area>/Actions/` for the React app. Never inline business logic in controllers,
MCP tools, or Filament resources.
Actions are the single source of truth for business logic and side effects
(notifications, syncs, etc.).

A step or a rule that two actions share is an action too, and they inject it.
`PrepareAgentEmail` checks the capability, the mailbox and the recipient limit, and
`QueueAgentEmailAction` composes it. A reusable read that returns records is a query class,
never an action.

An action is named for what it does, verb first, with no `Action` suffix: `CreateOpportunity`,
`PrepareAgentEmail`. The `Actions` namespace already says what it is.
`tests/Arch/ConventionsTest.php` fails a class in an `Actions` folder whose name ends in
`Action`. The 51 EmailIntegration actions that predate the rule are listed in that test, and
the list only shrinks.

The canonical shape is `final readonly`, with a single `execute()` method and
authorization plus tenant-ownership checks inside the action itself.
`tests/Arch/ConventionsTest.php` fails an action in `app/Actions` or in a package's `Actions`
folder that exposes another public method. Five package actions predate the check. They are
listed in that test, and the list only shrinks:

```php
final readonly class CreateOpportunity
{
    public function execute(User $user, array $data, CreationSource $source = CreationSource::WEB): Opportunity
    {
        abort_unless($user->can('create', Opportunity::class), 403);

        TenantFkValidator::assertOwned($user, $data, [...]);
        // ...
    }
}
```

- Enforced by `EloquentWriteOutsideActionRule` (PHPStan): Eloquent writes in
  controllers, MCP tools, Filament classes, or chat tools
  fail analysis. Pre-existing violations are grandfathered per-file in
  `phpstan.neon`. When you refactor one, remove its ignore entry
- The sysadmin panel may use Filament's native `CreateAction`/`EditAction` when the operation
  is a plain `Model::create()`/`->update()` with no extra logic. Side effects
  (e.g., notifications) must still be triggered via `->after()` hooks calling the
  appropriate action
- An action exists to keep business logic out of transport surfaces and to share one
  write between callers. A console command is neither: it has no `$user`, so the
  canonical `abort_unless` plus `assertOwned` shape does not apply. Give a command an
  action when a second caller shares the write, otherwise the logic lives in `handle()`
- When reviewing or refactoring code, extract inline business logic into action classes
- A structured payload is a class in a `Data` folder. Use spatie/laravel-data when untyped
  data becomes an object: a request, or a stored JSON value
  (`Relaticle\ImportWizard\Data\ColumnData`). Use a plain `final readonly` class when code
  builds the object with `new` (`App\Data\ListQuery`). No test tells the two apart, so a
  reviewer reads for a data object that only ever meets `new`
- Settings that a feature will keep adding to share one nullable `jsonb` column on their
  owner, named for the feature: `workspaces.ai_settings` holds every workspace-level setting
  for the assistant. A new setting is a new property, not a migration. Use a boolean or enum
  column only for a standalone setting that SQL filters or reports on
- A laravel-data class types that column: `App\Data\AiSettings` is the worked example. The
  model casts it with `AiSettings::class.':default'`, so a `null` column reads as the
  defaults. Each property carries its default in the constructor, and
  `#[MapName(SnakeCaseMapper::class)]` keeps the stored keys snake case. Readers use the typed
  property (`$workspace->ai_settings->webSearch`) and never index the raw array. The action
  that writes one setting rebuilds the object from the current values:
  `AiSettings::from([...$workspace->ai_settings->toArray(), 'web_search' => $enabled])`.
  `tests/Feature/Chat/AssistantSettingsTest.php` fails when the stored key or a default
  changes. `users.ai_preferences` and `users.notification_preferences` predate this rule and
  still use the `array` cast
- Name domain concepts plainly (`Plan`, not `AiPlan`). Context comes from the
  namespace
- `Support` holds code with no business rule in it: code that could ship as a standalone
  package, such as `App\Support\EmailAddress`. A class that knows a capability, a role, a
  sharing level or a workspace rule is an action, a query, a policy or a model method. No test
  reads for this, so a reviewer reads for a `Support` class that knows one

## Queries (the read path)

A reusable read is a query class, never an action. `tests/Arch/ConventionsTest.php` fails a
class under `Actions` named `List*`, `Find*`, `Search*`, `Get*` or `Aggregate*` ("keeps reads out
of the Actions folders").

| A read that is | Lives in |
|---|---|
| a predicate over one model's columns | a `#[Scope]` on the model |
| one entity's list, or a read across models | `app/Queries/<Domain>/<Name>Query.php` |
| a read only the React app needs | `app/Domain/<Area>/Queries/<Name>Query.php` |
| a read over a package's own models | `packages/<Name>/src/Queries/<Name>Query.php` |
| a read with one caller | inline in that caller |

A query class is `final readonly`. The five list queries implement
`App\Queries\Contracts\EntityQuery` and use `App\Queries\Concerns\ListsEntity`. The shape is
an interface plus a trait, not a base class, because three arch tests forbid inheritance in `App`.
The trait authorizes and bounds the workspace itself, so a transport cannot forget either:

````php
final readonly class CompaniesQuery implements EntityQuery
{
    use ListsEntity;

    // fields() and includes()
}

$page = $query->paginate($user, $request->toListQuery());
````

- Each transport maps its own input to `App\Data\ListQuery`. A query class reads no ambient
  user, request or workspace, because chat tools run in queued jobs. `tests/Arch/ArchTest.php`
  fails it ("takes the acting user and reads no ambient user, request or workspace")
- `CrmEntity::query()` owns which query lists which entity. A list query declares `fields()` and
  `includes()`, and the trait derives the rest
- `paginate()` is the entry for a page. A read that needs every matching record, such as
  `OpportunityAggregatesQuery`, calls `for()`, and `.ai/rules/queries.md` says how to refine it
- A query class never writes. `EloquentWriteOutsideActionRule` (PHPStan) covers every `Queries`
  folder, and `tests/Arch/ConventionsTest.php` fails one that `phpstan.neon` does not list
- `.ai/rules/queries.md` holds the filter grammar and the rest of the rules

## One fact, one owner

A fact more than one surface publishes gets an owner class, and every surface reads it.
The working examples: `CustomAttributeFilterSchema` owns filter operators,
`EntityFilters::definitions()` owns the filter names each entity accepts,
`App\Mcp\Schema\CustomAttributeSchema` plus `CustomAttributeType::inputFormat()` own how a
custom attribute is described to an agent, `CrmEntity::titleColumn()` owns the name column.
Facts that are a pure function of an enum case (a label, a format, a capability) live on
the enum, never in a private `match` inside a consumer.

The measurement that produced this rule: of four cross-surface axes, the two with an
owner class had zero drift and the two without had three, including a company owner the
REST API silently dropped while MCP and chat both wrote it.

`tests/Feature/CRM/SurfaceParityTest.php` is the gate for the surfaces that still carry
a per-entity copy: API form request, MCP tool, chat tool, MCP schema resource. Adding a
writable field or a relation include to one of them fails that test until the others
follow.

A query predicate over one model's columns has one owner too: a `#[Scope]` on that model,
such as `AgentConversation::ownedBy()` or `AgentConversationMessage::typed()`. Every
reader goes through it. A `DB::table` reader that wants plain rows keeps them with
`Model::query()->ownedBy($user)->toBase()` and never copies the `where` clauses. Readers
that each wrote their own filter drifted: `sentBy()` skipped the typed check and tagged
users `has-ai-usage` who had never typed. Scoped queries take no table alias, because
`whereKey()` and `whereRelation()` qualify columns with the table name, which Postgres
rejects under an alias. `tests/Arch/ConventionsTest.php` fails when a public method
outside a model, enum, or `Scope` class takes a query builder.

## Business language

One word per business concept. The model class owns the word, and code, tests and copy use it.

| Concept | Word | Retired |
|---|---|---|
| The tenant | workspace (`App\Models\Workspace`) | team |
| A user's place in a workspace | member (`App\Models\Membership`, `WorkspaceRole`) | the `editor` role key |
| A business the workspace tracks | company (`App\Models\Company`) | account as the record's name |
| A human the workspace tracks | person, people (`App\Models\People`) | contact as the record's name |
| A sale in progress | opportunity (`App\Models\Opportunity`) | deal as a label or as the record's name |
| A property a record carries beyond the built-in ones | custom attribute (`App\Models\CustomAttribute`) | custom field |

`team` survives in three places. Jetstream's own contract and event names keep it
(`AddsTeamMembers`, `TeamMemberAdded`). `teammate` is a person, not the tenant. A company's
team in the email composer (`company_team`) means the people at a CRM company. `tenant` is
the custom-attributes package's word and stays at that boundary: `TenantContextService`, and the
`team` relation name the package registers. Stripe objects already carry a `team_id` metadata
key, so billing still writes and reads it.

The model is `People` and the singular is person. `contact` survives where it names something
else. The opportunity's `contact` relation carries the "Point of Contact" label. "Contact us"
and the contact form are a verb and a page. On the email privacy page, contacts are addresses
and domains. `deal` stays the plain word in prose ("track a deal through the pipeline") and
never labels the record. Tool descriptions and schema resources keep both retired words as
synonyms, so a model maps the user's word to the right tool. What the assistant itself says is
rule 11 of the `CrmAssistant` prompt: the app's names, or the word the user chose.
`tests/Feature/Chat/CrmAssistantInstructionsTest.php` fails when that rule changes.
`NextStepSuggester` writes the chips above the message box and copies the reply's nouns, so
its prompt carries the same rule. `tests/Feature/Chat/NextStepSuggestionTest.php` pins it.

`tests/Arch/ConventionsTest.php` fails an identifier that uses `team` for the tenant, and any
use of the retired `editor` role key. It fails a bare `Contact` or `Deal` label anywhere in
source. It fails `contacts` and `a contact` in published copy: `lang/`, `resources/views/`,
`resources/js/` and each package's `resources/`. The gate reads no other form of the two
words, so a reviewer does.

`custom field` is retired everywhere: class names, tables and columns, the REST API
(`custom_attributes`), MCP and chat tool names, config (`custom-attributes`) and help page slugs
all say custom attribute. The word survives only where a user says it: rule 11 of the
`CrmAssistant` prompt and the `NextStepSuggester` prompt tell the model to answer in the user's
word. `tests/Arch/ConventionsTest.php` fails `custom field` in published copy: `lang/`,
`resources/views/`, `resources/js/` and each package's `resources/` and `lang/`. Nothing reads
code for the word, so a reviewer does.

`account` names the sign-in and a connected mailbox, never a company. The company's
"Account Owner" field keeps the word, and so does its `account_owner_id` column. No test can
tell these senses apart, so a reviewer reads for a company called an account.

## i18n enforcement

Two custom PHPStan rules (`app/PHPStan/Rules/`) forbid hardcoded user-facing
strings: `HardcodedUserFacingStringRule` (guarded methods like `label()`,
`heading()`, `title()`) and `HardcodedStaticPropertyRule` (guarded static
properties like `$navigationLabel`). Wrap user-facing strings in `__()`.
Some paths are deferred via explicit ignores in `phpstan.neon`. Don't add new
ignores without approval.

=== .ai/relaticle/chat rules ===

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
- A field reachable in a form of the app must be settable from chat; the
  assistant answering "that field isn't supported" is a bug, not a limitation
  to document.
- Every tool registered on `CrmAssistant` needs a label in `ChatClient::readingLabels()` or
  `proposingLabels()`, or the streaming shimmer falls back to "Running <tool name>…" and leaks the identifier.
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

=== .ai/relaticle/core rules ===

# Project

This is production code for a commercial SaaS product with paying customers.
Bugs directly impact revenue and user trust.

A rule that cannot name the artifact failing when you break it is decoration. Every
rule here names a class, a test, or a command, because the one abstract rule this file
used to carry ("never store the same fact in two places") was in force for the three
months two copies of the same field vocabulary drifted apart.

## Database

- This project uses **PostgreSQL exclusively**. Do not add SQLite/MySQL compatibility layers, driver checks, or conditional SQL
- Migrations must only have `up()` methods. Never write a `down()` method
- Prove a migration by rehearsing it on anonymized production data, never with a test. A test
  seeds the rows its author imagined. Production holds the rest: `creation_source = 'system'`
  meant both seeded samples and mailbox-synced contacts, which no fixture mixed. The rehearsal:
  1. Export read-only from production: `pg_dump -s` for the schema, `pg_dump -a -t migrations`
     so only the new migration is pending, and `\copy` of every table the migration reads.
     Replace personal columns in the export query (names, emails, bodies, free-text JSON values)
  2. Load the export into a scratch database. Tables loaded without their parents need
     `set session_replication_role = replica`. A migration that inserts needs a stub parent row
     for every enforced foreign key, because `migrate` runs with the checks on. Save a
     before-state query of the rows in scope
  3. Run `DB_DATABASE=<scratch> php artisan migrate --force` and confirm only the new migration
     ran. Diff the after-state against the before-state, row counts and the rows it must leave alone
  4. Run `migrate` again to prove it is a no-op, then drop the scratch database and delete the export
- A data backfill the query builder can express belongs in the migration, chunked with
  `eachById`: no models, no file access, no app code. This is the only shape that reaches a
  self-hosted install unaided. `2026_09_10_000000_convert_markdown_editor_custom_fields_to_rich_editor`
  is the worked example, and Spatie ships the same shape in `laravel-activitylog` UPGRADING.md
- A backfill that needs models, files, or another service is a command instead: it reports by
  default, writes only on `--force`, and re-runs after a partial failure. A migration can do
  none of that, because we never write `down()`
- A self-hosted upgrade is `docker compose pull && up -d`: migrations run, nothing else, so no
  command of ours ever runs there. Ship a change of storage shape behind a read-path shim that
  keeps the old shape working (`RichContentAttachments::getFileAttachmentUrl()` still serves a
  legacy bare-filename `data-id`), then queue the command from a migration, as
  `2026_09_15_150837_queue_rich_editor_attachment_backfill` does:
  `Artisan::queue($command, ['--force' => true])->onQueue('imports')->delay(now()->addMinutes(5))->afterCommit()`.
  Pgsql wraps every migration in a transaction, so without `afterCommit` a worker can start before
  the DDL lands. The delay holds the job until the deploy has restarted Horizon: a worker booted
  before the deploy does not know a new command, and on 2026-09-24 one failed
  `media:purge-unsafe-images` on both tries, so the purge never ran in production. `imports` is the long lane (300s, 2 tries, 256MB) where `default` allows 60s and one
  try, and `QUEUE_CONNECTION=sync` runs the command inline, so it stays chunked and idempotent
  either way. Never `Artisan::call()` in `up()`: the container entrypoint runs under `set -e`, so
  a throw there crash-loops the app and takes Horizon down with it. `tests/Arch/ConventionsTest.php`
  fails when a migration names a command that no longer exists, or queues one without a delay
- A migration that drops a column queued jobs still read or write ships with a deploy step:
  `php artisan horizon:pause` before `migrate`, `php artisan horizon:terminate` after. Otherwise a
  job still running the old code hits the missing column and fails with no retry.
  `2026_09_24_100100_backfill_agent_conversation_message_steps` is the precedent. A self-hosted
  upgrade needs nothing extra, because `up -d` stops the old container before migrating
- Every datetime column is `timestamp without time zone` holding **UTC**. Never write one from
  the database clock. That rules out `DB::raw('now()')`, `CURRENT_TIMESTAMP`, and `->useCurrent()` /
  `->useCurrentOnUpdate()` column defaults. Those resolve against the *session* timezone and
  write local wall-clock into a UTC column. Pass a PHP-side `now()` instead:
  `->update(['used_at' => now()])`. The pgsql connection pins `'timezone' => 'UTC'` so the two
  agree today. Do not rely on that. It is the safety net, not the contract.

## Dates

- Dates are immutable application-wide. `AppServiceProvider::register()` calls
  `Date::use(CarbonImmutable::class)`, so `now()`, `today()`, the `Date` facade, and
  every `datetime` cast return `CarbonImmutable`
- Never name the mutable `Carbon` class in code. `CarbonImmutable` does not extend it,
  so a type hint becomes a TypeError and an `instanceof` check silently turns false.
  `tests/Arch/ConventionsTest.php` fails on a bare `Carbon` anywhere in `app/`,
  `packages/`, `database/`, or `tests/`
- Type a date as `CarbonImmutable` when our own `Date::` factory or a model cast
  produced it. Use `CarbonInterface` when a vendor may still hand you a mutable date
- Build dates through `now()`, `today()`, or the `Date` facade. A hardcoded `Carbon::`
  static call bypasses the factory, and `CarbonToDateFacadeRector` rewrites it
- Steer the clock in tests with `$this->travelTo()`. `Carbon::setTestNow()` names the
  mutable class, so `CarbonSetTestNowToTravelToRector` rewrites it

## Quality Checks

The local loop is scoped to the change. GitHub CI (`.github/workflows/ci.yml`) is the
only full run: it executes lint, rector, PHPStan, type coverage, nine test shards and
eight Browser shards on every push to a pull request. The test and Browser shards run on arm
runners, and each of those jobs takes under 3 minutes when runners are free. Runs queue when
the organization's 20 concurrent jobs are taken.

After each change, while iterating:

1. `vendor/bin/pint --dirty --format agent`: fix code style
2. `composer test:affected`: the tests the branch's changes reach, picked from the TIA
   baseline and run on four processes. `-- --plan` lists them and runs nothing. When it
   refuses, or names a file it cannot place, run `php artisan test --compact <paths>`
   over the test files you touched and the tests that exercise the classes you changed
   (`grep -rl 'ClassName' tests`). The Running the suite section of `testing.md` has
   both forms

Once, before pushing:

3. `composer test:refactor`: rector over the app, then over the tests with `rector-tests.php`.
   `vendor/bin/rector --dry-run` alone skips the tests. Apply what it suggests with `composer lint`
4. `vendor/bin/phpstan analyse`: ensure no new static analysis errors
5. `composer test:lint`: `--dirty` only covers uncommitted files, so a file committed
   earlier in the branch is checked here (`pint --test --parallel`, whole repo)
6. `composer test:arch`: `ArchTest` and `ConventionsTest` fail CI on more branches than
   any other test class, and the Arch suite runs in 30 seconds

After a push, open the pull request if the branch has none, and watch the `Tests`
workflow as a background task:
`gh run watch --exit-status $(gh run list --branch <branch> --workflow Tests --limit 1
--json databaseId --jq '.[0].databaseId')`. Never a `sleep` loop. Fix what it reports
and push again.

Never run `composer test:pest`, `composer test:pest:full`, `composer test:type-coverage`
or `composer test:browser` locally to confirm a commit or a push. CI runs all four on the
pushed commit, and a local run slows every other workspace on the machine: the full suite
takes 116s alone and 514s beside three other heavy jobs. Run one locally only to reproduce
a CI failure, scoped to the failing file.

Do not add new PHPStan ignores without approval. All parameters and return types must be explicitly typed. Untyped closures and parameters fail type coverage in CI.

## Fixing & Verification

- Never change production code solely to make a test or CI pass. A failing check
  means one of: production bug, wrong assertion, or test-state leak. Diagnose
  which first, then fix at that layer. A production behavior change must be
  justified on its own merits and covered by its own dedicated test.
- After any fix, re-run the original failing repro (test, browser flow, query)
  and show the new output before claiming it is fixed. "Should work now" is not done.
- Debug production errors by reproducing them locally first (failing test, seeded
  data, or browser repro with the real queue). Production access (Tinkerwell/SSH)
  is for short read-only queries that capture the failing payload or state.
  It is never the iteration loop.
- When a failing operation has a working sibling (approve vs reject, one entity
  type vs another), diff the two code paths first. It is the fastest localizer.

## Minimal Change

- Default to the smallest change that satisfies the requirement. Every new file,
  script, DB column, or abstraction must be justified by an explicit need. When
  in doubt, leave it out and propose it instead.
- Internal contracts (chat tool schemas, action signatures, internal APIs) have
  no external consumers. When extending one, migrate all callers in the same
  change. Never leave deprecated parameters, fallbacks, or dual old/new paths.
- Environment-specific developer data belongs in `database/seeders/LocalSeeder.php`.
  Never put it behind an `app()->environment()` branch inside `app/Actions/` or
  other production code.

## Code shape

The reference is the framework's own code and Spatie's packages. Measured on the installed
versions, nine of their methods in ten are under about 20 lines, and ninety-nine in a hundred
are under about 50. Each rule below names what fails when it is broken.

- A method stays within 60 lines. `MethodLengthRule` (PHPStan, `app/PHPStan/Rules/`) fails a
  longer one. Extract a step and name it for what it returns. `packages/SystemAdmin` is outside
  PHPStan, so the cap does not reach it.
- The methods that were already longer are listed in `phpstan-method-length.php`, and that list
  only shrinks. A listed method that grows fails. One that shrinks has its entry lowered, and one
  that fits has it removed. `tests/Arch/ConventionsTest.php` fails an entry whose method is gone.
- A class is named for its role where its directory carries one: `Command`, `Controller`,
  `Request`, `Resource`, `Mail`, `Observer`, `Policy`, `Tool`, and `Filter` and `Sort` under
  `app/Queries`. `tests/Arch/ConventionsTest.php` fails a class there without the suffix.
- Code reaches the network, the shell, and a wait through `Http`, `Process`, and `Sleep`. A test
  can fake each of them, and nothing can fake the raw call. `tests/Arch/ArchTest.php` fails a
  direct Guzzle client, `curl_*`, Symfony `Process` or `HttpClient`, `sleep()`, and `usleep()`.
- Before writing any code, look for the native way, and use it when one exists. Look in PHP, then
  the framework, then a package from `composer.json`, then this codebase. This holds for every helper,
  class, config value, middleware, script and CI step. For a package, read its docs and its `vendor/`
  source for the switch it already ships: a config key, a middleware, a contract, an `extend()` hook.
  Write your own code only for what nothing native expresses, and name in the PR body the native option
  it ruled out. Sentry's `tracing.views` key and its `SentryTracesSampleRate` job middleware replaced a
  custom traces sampler this way. Rector's Laravel sets rewrite the hand-rolled forms they know, and
  `composer test:refactor` fails until the rewrite is taken. Rector knows only some forms, so a reviewer
  reads for the rest.
- A model or a job states its configuration as PHP attributes: `#[Fillable]`, `#[Table]`,
  `#[Unguarded]`, `#[Tries]`, `#[Timeout]`, `#[Backoff]`, `#[UniqueFor]`. Rector rewrites the
  property form, and `composer test:refactor` fails until the rewrite is taken. Code that needs
  the number at runtime reads a class constant the attribute also uses, as `SendEmailJob` does
  with `TIMEOUT_SECONDS`. `$this->timeout` no longer exists once the attribute replaces it.
- A queued Mailable or Notification declares `#[Tries]` and `#[Backoff]`, or inherits them as every
  `InboxNotification` does. The default queue tries a job once, so one mail provider 502 loses the
  message. `tests/Arch/ConventionsTest.php` fails a queued mail class without them.
- An accessor is `Attribute::get()` with a typed closure and a `@return Attribute<TGet, never>`
  docblock. Larastan reads the property type from that docblock, so PHPStan reports the
  attribute as an undefined property without it.

## Comments

Write code that needs no comment. In a finished diff, 90%+ of the code carries zero
comments: names, small methods, and a test named for the behaviour say it all. A comment
is the exception that admits the code could not.

- A comment states only what code cannot: a non-obvious *why*, a magic value's source, or
  a warning against a refactor that looks safe. Never what the code does.
- Cap it at 2 lines. Longer rationale belongs in the PR body or the commit, not the file.
- Never narrate the diff (`// added to fix X`), argue it (*without this*, *otherwise*,
  *this ensures*), or carry traceability (ticket IDs, criterion tags). The reviewer reads
  the PR; the next reader reads the code.
- No comments in tests. The test name carries the intent.
- Docblocks carry types, generics, and array shapes PHPStan cannot infer. Never prose.
- Draft with comments if it helps you think. Before handing over the diff, re-read every
  `//` you added and delete any the code already says.

## Scheduling

- All scheduled commands go in `bootstrap/app.php` via `withSchedule()`, not in `routes/console.php`
- A package the self-hosted build deletes schedules its own commands from its provider with `callAfterResolving(Schedule::class, ...)`, as `CloudServiceProvider` does. No test reads for this

=== .ai/relaticle/custom-attributes rules ===

# Custom Attributes

- Models using the `UsesCustomAttributes` trait handle `custom_attributes` automatically. Do NOT manually extract, strip, or call `saveCustomAttributes()` in actions
- The trait merges `'custom_attributes'` into `$fillable`, intercepts it during `saving`, and persists values during `saved`. Just pass `custom_attributes` through in the `$data` array to `create()`/`update()`
- Tenant context for the custom-attributes package follows the bound `CurrentWorkspace`: `OpenWorkspace` binds it for a page of the app, and `SetApiWorkspaceContext` sets the tenant itself for an API or MCP request. Actions don't need `withTenant()` wrappers
- `CustomAttributeValidationService` intentionally uses explicit `where('tenant_id', ...)` with `withoutGlobalScopes()`. This is defensive and correct; don't change it to rely on ambient state
- Every write path that is NOT behind `OpenWorkspace` or `SetApiWorkspaceContext` (chat action approval, queued jobs, webhooks, commands) runs inside `CurrentWorkspace::within($workspace, fn () => ...)` before saving custom attributes. It binds the CRM workspace and the custom-attributes tenant together and restores both, also when the callback throws. Without the tenant, `TenantScope` reads no field definitions and `saveCustomAttributes` saves nothing. Never hand-roll the `TenantContextService::setTenantId()` try/finally in new code
- Writing null/empty for a custom attribute is how a value is cleared. Never skip or filter out "empty" values on save; only keys absent from the payload are left untouched. Verify any persistence change in both directions (set a value AND clear it), through both the form of the app and the chat/API path
- Retire a field type by deleting its definition from `FieldManager::DEFAULT_FIELD_TYPES` in `packages/CustomAttributes` and keep its `CustomAttributeType` case. Stored rows still need a type name and a write format when a schema lists them, and `CustomAttributeType::from()` throws without the case. `FILE_UPLOAD` is the precedent
- Sections, field width, conditional visibility and validation rules were removed from `packages/CustomAttributes`, so no custom attribute is ever required. The REST API, MCP schema and chat tools still report `required` as `false` to keep their shape. The `width`, `custom_attribute_section_id` and `validation_rules` columns and the `custom_attribute_sections` table remain unread. These features are never a parity gap: do not add them back to a chat tool, an MCP tool or the API. No test reads for this, so a reviewer does
- Deleting a field definition is permanent: the package observer deletes its options and every stored value with it. `CustomAttributeDefinitionValidator::forDelete()` owns the gate the settings form applies: never a system-defined field, and an active field only when no record holds a value. `DeleteCustomAttribute` re-checks it inside the approving transaction
- Pass `attributeCode` to `CustomAttributes::writing()` whenever a write carries provenance (`source`, `confidence`, `reasoning`, `citations`), so sibling attributes written in the same save keep their own metadata (`AttributeAutofillTest`)
- A route that writes a value outside a record form checks the update right on that record and refuses a `read_only` attribute itself, as `RecordValues::write()` does. `EditHistoryTest` and `AttributeAutofillTest` fail when either check goes

=== .ai/relaticle/testing rules ===

# Testing

The suite follows the Testing Trophy. Every test file must live inside one of
these directories. They are the phpunit testsuites, and
`tests/Arch/TestSuiteIntegrityTest.php` fails if a `*Test.php` exists anywhere
else (files outside a declared suite silently never run):

| Layer | Directory | Scope |
|---|---|---|
| Architecture | `tests/Arch/` | structural rules, module boundaries |
| PHPStan rules | `tests/PHPStan/` | tests for the custom static-analysis rules |
| Smoke | `tests/Smoke/` | HTTP-level route smoke |
| Workflow | `tests/Feature/` | the bulk of the suite, through real entry points |
| Browser | `tests/Browser/` | critical paths only |

There is deliberately **no `tests/Unit/` suite**. Do not create new top-level
test directories; if one is ever needed, declare it in BOTH `phpunit.xml` and
`phpunit.ci.xml`. `TestSuiteIntegrityTest` enforces that the two stay in sync.

## Rules

- Do not write isolated unit tests for action classes, services, enums, or other
  internal code. Test them through their real entry points (the routes of the app,
  API endpoints, MCP tools, sysadmin resources). Isolated unit tests of internals
  create maintenance burden without catching real bugs.
- A page of the app is tested over HTTP: `assertInertia()` or `inertiaProps()` for what it
  shows, and a plain `post`, `patch` or `delete` for what a button does. A right needs a
  test on the route that does the work, because a hidden button protects nothing.
- Never weaken an assertion, delete a test, or special-case production code just
  to turn the suite green. If a test asserts a stale value, fix the assertion;
  if state leaks between tests, fix isolation in the test layer. Never push
  compensation into production code.
- Never write tests that assert on source code as text (reading a Blade/PHP file
  and checking it contains a string). They break on refactors and pass on broken
  behavior. Test the rendered/runtime behavior instead.
- A marketing test never quotes marketing copy. Every string in `packages/Cloud/lang/en.json` is a
  sentence used as its own key, so a quoted sentence fails on every copy edit, with or without
  `__()` around it. Assert structure through `PageStructureTest`, a fact through its owner (`Plan`,
  `config()`, a route), and a branch through an id or a `data-` hook.
  `tests/Arch/ConventionsTest.php` fails a quoted string of three words or more that sits inside a
  key of that file. The test files that predate the rule are listed there with their counts, and
  the list only shrinks.
- Do not write tests for migrations, schema changes and backfills included. Rehearse them on
  anonymized production data instead, as the Database section of `core.md` describes.
  `tests/Arch/ConventionsTest.php` fails when a test outside `tests/Arch/` loads a migration file.
- `tests/Pest.php` binds `TestCase` + `LazilyRefreshDatabase` for the Feature,
  Smoke, and Browser suites. Don't repeat `uses(...)` per file there.
- Use `mutates(ClassName::class)` in test files to declare which source classes
  each test covers
- Run mutation testing per-class as a code-review tool (no CI gate):
  `php -d xdebug.mode=coverage vendor/bin/pest --mutate --class='App\MyClass' tests/path/`
- Use `$this->travelTo()` in tests that depend on day-of-week or weekly intervals
  to avoid flaky boundary failures
- A test that counts rows made today fixes its clock too. The factories stamp `created_at` one
  minute apart, going back from now, so the 30th row belongs to yesterday until 00:30 UTC.
  `CrmAssistantInstructionsTest` and `SetupConversationTest` failed on main every night in that
  half hour. Start the test with `$this->travelTo('2026-11-13 10:00:00')`.
- Match test organization to existing conventions: before creating a test file,
  search `tests/` for files covering the same class or feature and extend those
- A negated arch expectation covers one layer: `expect($layer)->not->toUse(...)` inside a
  `foreach`. Pest fails `expect([$a, $b])->not->toUse(...)` only when every layer violates
  at once. Two module-boundary checks passed that way with 20 violations behind them.
  `tests/Arch/ConventionsTest.php` fails the multi-layer form. Plant a violation to prove a
  new arch check before trusting it

## Running the suite

- The normal local run is `composer test:affected`. Pest reads the baseline the
  `TIA Baseline` workflow records and lists the test files the branch's changes reach.
  `bin/test-affected.sh` runs them with TIA off on four processes, because a TIA run
  records coverage at 2.5 times the CPU. A seeded bug in `CreateOpportunity` broke 28
  tests in 9 files. This run caught all 28 in 50s. The files `grep` picked caught 19.
  The Quality Checks section of `core.md` lists the whole loop.
- The command refuses past 60 files: the change reaches most of the suite, or no
  baseline matches the checkout. A change to `composer.lock`, `phpunit.xml`,
  `pnpm-lock.yaml` or `vite.config.js` voids the baseline until the workflow records on
  it. Then the run is scoped by hand: `php artisan test --compact <paths>` over the test
  files you touched and the tests that exercise the classes you changed.
- The command names the files coverage cannot place: `config/`, `routes/`, `bootstrap/`,
  JavaScript and CSS. Pick their tests by hand. Coverage also records no edge for a file
  a test reads from disk, so `PestTiaRuntime::FILES_ARCH_TESTS_READ` maps those to
  `tests/Arch`. A new test that reads a file adds its path there.
- `pestphp/pest` installs from the `ManukMinasyan/pest` fork, branch
  `tia-warmup-worktrees-5x-2`: the fork's commits rebased onto upstream `5.x`. Stock Pest
  cannot fetch a baseline inside a git worktree (pestphp/pest#1914, still open) and has no
  `trustDefaultBranch()`. Return to `^5.0` when both ship.
- A hand-picked run over more than one file goes parallel on four processes:
  `php artisan test --compact tests/Feature/Api/V1 --parallel --processes=4`. Those 15
  files take 73s in one process and 28s in four. A parallel run accepts one path. For
  several files, pass the directory they share and name them:
  `--filter='(NotesApiTest|TasksApiTest)::'`. Keep the directory, because the same filter
  over the whole suite loads every test file and gains nothing. One file stays in one
  process: each worker migrates its own database first. Four processes beat one per core
  (33s) while other workspaces share the machine.
- The merge gate is the `Tests` workflow on GitHub, which runs the complete suite on
  every push to a pull request. After a push, watch it as a background task. Do not run
  the complete suite locally to confirm a push.
- `composer test:pest` (parallel, TIA enabled, excludes Browser) and
  `composer test:pest:full` (non-TIA) stay available for reproducing a CI failure that
  a scoped run cannot, and for recording a TIA graph. TIA replays a cached pass whenever
  a test's edges are unchanged, so it cannot see time-dependent failures (`travelTo`,
  expiring tokens), `.env` edits, or dynamic dispatch it did not trace while recording.
- Every run's `Record Shard Timings` job rebuilds `tests/.pest/shards.json` from the JUnit
  reports of its test and Browser shards, red shards included. A cancelled run records nothing.
  The next run restores the newest recording from its own branch, then from main, before Pest
  splits the suite. A class with no recording yet is dealt round-robin, so a new test class is
  placed by time from the second run of its pull request.
  `tests/.pest/shards.json` is only the fallback for a run that finds no recording, so do not
  refresh it with a local `composer test:update-shards`: a laptop's timings skew the split.
  Refresh it with `php bin/shard-timings.php <dir>` over a main run's `junit-*` artifacts.
- `composer test:evals` runs the recorded asks in `tests/Evals` through the real assistant on
  real models, and scores them. It calls Anthropic and OpenAI, so it costs money and needs both
  keys in the process env or `.env`. A plain `pest` skips every case in seconds, and CI's `Tests`
  workflow never runs it. The `rela-evals.yml` workflow does every Monday, one job per model, and
  uploads `storage/evals/*.json`. A job fails when its pass rate drops below the model's
  `min_pass_rate`. Committed baselines live in `tests/Evals/baselines/`, and its README lists each
  one. Before merging a change to Rela's prompt or tools, run it on the branch:
  `gh workflow run rela-evals.yml --ref <branch>`.

## Keeping the suite fast

Every job of a pull request's `Tests` run finishes in under 3 minutes. A job takes its setup,
about 35s for a test shard and 75s for a Browser shard, plus its slowest lane. CI splits the
suite by class over nine test shards of four processes and eight Browser shards of three, and a
class runs in one process. One 379s class once held its shard at 451s while the other shards
finished in 150s.

- A test class stays under 130s in CI and a Browser class under 90s. A crowded shard ran one
  class 23% slower, so the `Record Shard Timings` job fails only a class past 160s or 115s:
  `php bin/shard-timings.php --over-budget`. Split the file. Move tests to a second file in the
  same directory and keep every name. `FilterBarTest` became four files that way.
- A slow runner slows every class in its shard: one ran `MenusTest` in 143s where it takes 86s.
  `bin/shard-timings.php` compares each shard's classes with the last recording. A shard that ran
  slower than the other shards of its kind has its times scaled back to their pace before they are
  recorded. A class that grew alone keeps its time, and so does a suite that slowed in every shard.
  `tests/Arch/ShardTimingsTest.php` fails when any of that changes.
- Helpers that two test files share are plain functions in `tests/Helpers/functions/`, and a
  dataset they share sits in a `Datasets` directory beside the tests. Pest loads both at boot. A
  function declared in two test files is a fatal error in any run that loads both.
- A Browser test signs in with `visitAs($user, $path, $width, $height)`, which acts as the user
  and opens the page at that size. The login form cost 0.71s a test in CI, 510s over the suite.
  `tests/Arch/ConventionsTest.php` fails a file under `tests/Browser` that calls
  `loginViaBrowser()`, outside `Auth`, `Onboarding` and the files that test lists.
- The browser plugin retries every page call in one-second attempts until its 30s timeout
  (`AwaitableWebpage::__call`). A `script()` whose promise takes over a second never finishes
  inside an attempt, so it runs about thirty times and returns 30 seconds late. Wait in PHP, then
  read: `$page->wait(1.2)->script($read)`. Two tests in
  `tests/Browser/CRM/FilterBarChipTypesTest.php` ran 64s and 34s before that change and 6s and 3s
  after. No test reads for this, so the class budget is what catches it.
- Every dataset case of a page test mounts the page again: about 0.6s in a test shard and 3s in
  a Browser shard. Give a case its own row when its failure needs its own name. Otherwise loop
  inside one test. No test reads for this.
- A static that outlives the application is reset in `Tests\TestCase::createApplication()`.
  Livewire's back-button cache flag is the example: a component that threw left it set, and the
  next test's response carried no-cache headers. Run the `ProposalPlanCardTest` case that refuses
  a client-set editing target before `tests/Feature/Media/PrivateDiskTest.php` in one process,
  and the second fails without the reset.
- To find where a slow run went, download its `junit-*` artifacts and sum `time` per class. The
  shard that holds the largest class is the slow one. A job's step timings show its setup.

=== .ai/relaticle/ui rules ===

# UI

## Verifying visual work

- Verify every visual change with an agent-browser screenshot (light + dark, and
  393px wide for any screen of the app) before reporting it done. Never make
  the user act as the renderer.
- Any change to a React page, a Blade view of the website, or a page of the sysadmin
  panel must be clicked through with agent-browser (including empty-state data) before
  being reported done. Tests passing is not sufficient for UI work.
- agent-browser and the Browser suite both drive Chromium. CI runs WebKit only
  for test files tagged `pest()->group('webkit')`, in the `Browser Tests (WebKit)`
  job of `.github/workflows/ci.yml`. That job runs on pushes to main and before a
  release deploy, never on a pull request, where a defect that only WebKit shows
  passes every gate. After the Chromium pass, run the browser tests for the surfaces
  you changed in WebKit: `php artisan test --compact <files> --browser safari`.
  Install the engine once per machine with `pnpm exec playwright install webkit`.
- When WebKit breaks a surface Chromium passes, tag the test file that covers it
  with `pest()->group('webkit')`, so CI keeps checking it in WebKit.
  `tests/Browser/CRM/RichEditorBrowserTest.php` is the example: a rich editor
  selection froze Safari while every Chromium test passed.
- An SVG that reaches the page as a string (`svg()->toHtml()` inside `@js`, a
  JavaScript template) carries its own size class:
  `svg('ri-claude-fill', 'size-full')`. With only a `viewBox`, Chromium stretches
  it to its flex slot and WebKit collapses it to 0x0.
  `tests/Browser/Chat/ModelPickerTest.php` fails under `--browser safari` when a
  model picker icon loses its size.
- A visual bug the reporter sees and agent-browser does not show is an engine
  difference until proven otherwise. Reproduce it in WebKit before changing
  code, then re-run that repro after the fix.

## Marketing & demo surfaces

- Mockups of the product (hero tabs, demos) mirror the real app UI 1:1.
  Screenshot the actual app first and match sidebar, spacing, and component
  placement. External sites (e.g. attio.com) are inspiration for concept only,
  never for visual specifics.
- Use design tokens from `resources/css/theme.css`; don't introduce ad-hoc pixel
  values or colors without a semantic token.
- Demo/example content (names, companies, conversations) must read like real CRM
  data for the buyer persona. No placeholder-looking values.

## Stylesheets

- Each Tailwind entry lists its sources with `@source`, and `app.css` turns automatic detection off with
  `source(none)`. Detection reads `.gitignore`, which the Docker build never sees, so the image once
  scanned all of `vendor/` and shipped different CSS from production.
- A class written in a directory no entry lists never reaches the CSS. Add the directory to the entry
  whose pages render it.
- The docs, help, marketing and blog pages load `packages/Cloud/resources/css/cloud.css`, which imports core `app.css` and
  lists Cloud's own `@source` directories. `documentation.css` only `@reference`s `cloud.css`, because the docs shell loads
  both. It emits no utilities.
- The Dockerfile frontend stage copies or mounts every `@source` path. `tests/Arch/ConventionsTest.php`
  fails a path that does not exist or that the stage cannot see.
- Cloud's own stylesheets are exempt from that stage check, because the image never builds them. No core stylesheet may
  name `packages/Cloud`, and `tests/Arch/ConventionsTest.php` fails one that does.
- The React app has one stylesheet, `resources/css/react/theme.css`. It loads nothing of Filament's. `theme.css` holds the
  tokens every surface shares, and `shadcn.css` names them for the parts in `resources/js/components/ui`.
- With Cloud present, the app loads `packages/Cloud/resources/css/react/theme.css` and the sysadmin panel
  `packages/Cloud/resources/css/filament/admin/theme.css` in place of the core ones. Each imports its core theme and adds
  Cloud's `@source` directories. A class added to a Cloud billing page or sysadmin page reaches CSS only through them, and
  `packages/Cloud/tests/Feature/AppPanelThemeTest.php` pins the swap.

## Phones and tablets

- The app has its own phone design: five tabs, two-line rows, bottom sheets and full-screen forms. A new or
  changed screen ships with it in the same pull request, never as a follow-up.
- Read `.ai/rules/phone.md` before you touch a screen of the app. It names the owner of each part, the sizes, and how a
  picker becomes a sheet.
- `tests/Browser/Panel/PhoneScreensTest.php` opens the main screens at 320px and fails a page that scrolls sideways, a
  bar button under 44px, or an input under 16px, which iOS zooms into.
- A phone is one definition with two copies: `phoneOnItsSide()` in `vite.config.js` for CSS, and
  `resources/js/lib/phone-screen.js` for scripts. `tests/Arch/ConventionsTest.php` fails when they differ.

## Menus

- Every menu of the app draws from five tokens in `resources/css/theme.css`: `menu-row` (32px rows),
  `menu-icon` (16px icons), `menu-max` (the 28rem height cap), `menu` (10px panel corners) and `menu-item`
  (6px row corners). Two parts apply them: `DropdownMenu` (`resources/js/components/ui/dropdown-menu.tsx`) for a list of
  actions, with `IconMenu` for one that hangs from an icon, and `Panel` with `PanelItem`
  (`resources/js/components/Panel.tsx`) for a list or small form with a search box or steps.
- Build a new menu from one of the two and never write a raw height, icon size or radius. A phone sheet keeps its taller rows.
  `tests/Browser/Panel/MenusTest.php` opens Views, View settings, the filter picker, Import / Export and a column menu,
  and fails when a row, an icon or a corner leaves the spec. A new menu joins its dataset.
- A menu stops at `menu-max` (28rem) or at the room the window leaves it, whichever comes first, and only its list scrolls.
  `tests/Browser/Panel/MenusLayoutTest.php` fails a menu that runs past the window at 320px tall.
- A menu marks its current item with a 16px check at the row's end (`PanelItem isChosen`), and never with a fill or a text
  color. A fill on a row means hover or keyboard focus. `MenusLayoutTest.php` fails a current row that is filled, recolored
  or missing its check in Views, the sort chooser and a column menu.

## Chat components

- The chat draws every control from one set in `resources/css/theme.css`, sized by the `chat-*` radius and spacing
  tokens: `chat-icon-button`, `chat-button` (with `chat-button-primary` and `chat-button-danger`), `chat-composer-button`,
  `chat-link`, `chat-line`, `chat-menu-row`, `chat-chip` and `chat-notice`. The parts in
  `resources/js/components/chat/parts.tsx` wrap the common ones.
- The classes sit in `@layer components`, so a utility on the element still wins for one use. `chat-chip` stays unlayered
  because the reply renderers emit it as bare HTML, so a utility cannot resize it.
- A new chat control uses one of them, and a new kind of control is added to the set first.
  `tests/Arch/ConventionsTest.php` fails a `<button>` under `resources/js/components/chat` that carries no `chat-` class.
- A record field draws from one row set wherever the chat shows it: `chat-field`, `chat-field-label`, `chat-field-value`,
  `chat-value-old`, `chat-value-arrow`, and `chat-chip-old` for a replaced option. `ProposalValues.tsx` draws it for the
  pending card, and `Receipts.tsx` and `Blocks.tsx` use the same classes. The arrow and the new value wrap as one group,
  never by a character count. No test reads for this, so a reviewer reads for a field row that leaves the set.
- Every bordered block in a reply or the dock (records table, record card, plan, feedback box) is a `chat-block`, and
  its top row is a `chat-block-header` holding a `chat-block-icon`, a `chat-block-title` and an optional
  `chat-block-meta`. Decision buttons sit in a `chat-block-footer`. User bubbles, the composer and the inline edit box
  round with `rounded-chat-bubble`. `tests/Arch/ConventionsTest.php` fails `rounded-chat-block` or `rounded-2xl` written
  in a chat component or script.
- A reply keeps one rhythm and one left edge. Turns sit `chat-turn` apart and the parts of one reply (tool caption,
  text, blocks, sources, receipts, actions) `chat-part` apart. Prose, captions, line icons and blocks start on the same
  x: `chat-line` bleeds its hover padding outward, and `chat-actions` pulls the first icon button onto the text edge.
  Small status text (the tools a turn ran, a receipt's head, the sources label) is a `chat-caption`. Menus draw on
  `chat-menu-panel` with `chat-menu-row` rows. No test reads for spacing or alignment, so a reviewer reads for a margin
  or `px-1` that moves a part off the edge.

## Scripts

- `vite.config.js` builds every script that imports a package. Never add a second bundler, a build script in `bin/`, or a
  committed `dist/` file: a committed bundle drifts from its source, and only an extra CI check catches it.
  `tests/Arch/ConventionsTest.php` fails a `dist/` directory under `resources/` and a `bin/` script that imports a bundler.
- A script with no imports that the sysadmin panel loads through Filament's `Js::make()` stays unbuilt in
  `packages/SystemAdmin/resources/js`, as `payload-guard.js` does. `php artisan filament:assets` publishes it to `public/js/`.
- The app has two documents. `resources/views/app.blade.php` holds the pages with the menu, and
  `resources/views/standalone.blade.php` the ones without it, such as sign-in and an invitation. Both load no Livewire,
  Alpine or Filament script, and `tests/Feature/CRM/ReactFrameTest.php` fails when Livewire or Alpine comes back. What every
  page shows (a banner, a window) is drawn in `resources/js/components/frame/Frame.tsx`, and what the head needs is an
  include from `resources/views/document`.
- A script that both documents or the chat share and that needs no React sits in `resources/js/lib` or
  `packages/Chat/resources/js/chat` as plain JavaScript.

## Icons (Lucide)

- UI icons are Lucide through `mallardduck/blade-lucide-icons`: `lucide-<name>`, outline only. Take names from
  Lucide's current list. The package still ships pre-1.0 aliases with stale artwork, such as `check-circle` for
  `circle-check`.
- Every Lucide icon carries the `lucide` class from `config/blade-lucide-icons.php`, and `resources/css/theme.css`
  draws it at a 1.75 stroke. A raw `<svg>` that draws `IconPath` data sets `stroke-width="1.75"` itself.
- A React component imports its icon from `lucide-react`. An icon the server chooses, such as that of a record type or a
  settings page, arrives as path data from `IconPath` and is drawn by `PathIcon.tsx`.
- Filament's own icons map to Lucide in `App\Support\PanelIcons` for the sysadmin panel, registered in
  `AppServiceProvider`. `tests/Feature/SystemAdmin/PanelIconsTest.php` fails when the panel draws Filament's default set.
- Brand logos (GitHub, Discord, Claude, OpenAI, Google) stay Remix Icon `fill`, because Lucide draws no brand logos.
- `App\Support\IconPath::for()` turns an icon into one `d` for chat chips and record glyphs. It throws on an SVG
  element it cannot convert.

=== .ai/relaticle/workflow rules ===

# Workflow

## Decisions

- For design decisions, present numbered/lettered options with a comparison
  matrix and one clear recommendation. Batch independent questions so they can
  all be answered in a single message; expect one-character answers.

## Guidelines pipeline

- `CLAUDE.md`, `AGENTS.md`, and `GEMINI.md` are compiled artifacts. Edit the
  sources in `.ai/guidelines/relaticle/`, then run `php artisan boost:update`
  and copy `AGENTS.md` to `GEMINI.md` (boost does not write it). Never edit the
  compiled files directly; `tests/Arch/ConventionsTest.php` fails when they drift.
- A bundled Boost line that contradicts a rule here is deleted, never argued with.
  Copy the bundled file to the same path under `.ai/guidelines/` and delete only that
  line: `.ai/guidelines/php/core.blade.php` replaces Boost's `php/core`.
  `tests/Arch/ConventionsTest.php` pins each deleted line and fails when Boost changes
  the file, so the copy is refreshed instead of going stale. An override never adds
  text. Project rules go in `.ai/guidelines/relaticle/`.

## Releases

- Merge to main and tag only on explicit instruction, never on your own. One standing instruction
  exists (founder, 2026-12-02): the `relaticle-seo` skill merges its own pull request when it
  changes only copy in existing marketing views, `competitor-facts.php` and the
  `packages/Cloud/lang/*.json` files, never a protected page (home, pricing, security, terms,
  privacy) and never a test. Every check on the head commit is green first, and it merges at most
  three a day. The skill's own gate enforces this, and no test in this repository reads for it.
  It never tags and never starts a deploy.
- Security fixes to dependencies come from Dependabot security updates (`.github/dependabot.yml`),
  one pull request per ecosystem group, and a person merges and releases them like any other.
  Packagist can list a Composer advisory hours or days before GitHub's advisory database. Then
  Oh Dear's `SecurityAdvisoriesCheck` (`HealthServiceProvider`) alerts first, and a person runs
  `composer update <package> -W`, which skips versions with advisories, and opens the pull request.
- A release that fixes a vulnerability also raises `RELATICLE_MINIMUM_SAFE_VERSION` on relaticle.com,
  so self-hosted installs below it show the red notice. Release notes cannot carry this, because
  they are generated and `fix(security)` also covers CSP tweaks. No test reads for it
- A pull request that renames or removes Livewire state an open tab of the sysadmin panel still sends, such as
  a form's state path or a public property, also moves the default of `release_token` in `config/livewire.php`
  to the next letter (`'a'` to `'b'`). relaticle.com and manual installs set no `APP_VERSION`, so that
  default is their token. Without the change, a tab opened before the deploy can save empty values over
  a record. Leave the letter alone otherwise, because each change makes every open tab ask for a
  reload. Docker images use their version instead. No test reads for it
- Procedure: merge → `git checkout main && git pull` → confirm local and remote
  parity (`git log origin/main..main` and the reverse are both empty) → tag
  `vX.Y.Z` (minor for features, patch for fixes) → `git push origin <tag>`.

## Issues and milestones

- Milestones are **product themes, never releases**, and never carry a version
  number. Releases are cut from merged PRs and land continuously, so a milestone
  can never track a version: naming them `vX.Y` guaranteed drift, and it did.
  `v3.5.0` shipped the chat rebuild and MCP work while the `v3.5` milestone held
  one unstarted issue that did not ship.
- The live themes are `Infrastructure & Data`, `Integration Platform`,
  `User Experience`, `Billing & Monetization`, and `AI Intelligence`. Each carries
  its scope in its GitHub description. Put a new issue in the theme it belongs to;
  do not re-sync milestones with release tags.
- Milestones carry no due dates. A theme is not time-boxed, and a permanently
  overdue date trains everyone to ignore the field.
- Every issue gets a milestone, an issue type (Bug, Feature, or Task), and a
  Roadmap project status (default Todo). Ask which milestone before choosing one.
  Issue type is set with the GraphQL `updateIssue` mutation and `issueTypeId`;
  `gh issue edit` does not support it.

## External communication

- PR/issue comments, Discord replies, and any other outbound text: show the
  draft and wait for an explicit "post" before publishing.
- Never claim a product capability (in PR bodies, replies, docs) without
  verifying it works in the current codebase. Feature claims must be backed by
  code or a browser repro.

=== .ai/relaticle/writing rules ===

# Writing

Everything this repo publishes is product surface: marketing pages, help and
docs content, blog posts, UI strings, lang files, commit subjects, and PR
bodies. Buyers read it. Search engines and AI assistants index it.

## No em-dashes

Never use an em-dash (U+2014) in copy, docs, comments, commits, or PRs.

The glyph is half the problem. The tell is the cadence it carries: a short
clause, the dash, then an appositive restating the clause.

    Bad:  Export anytime — your data is yours.
    Bad:  Export anytime, your data is yours.
    Good: Export anytime. Your data is yours.

Swapping the dash for a comma keeps the cadence and fixes nothing. Rewrite the
sentence. Two sentences usually, or a colon when the second half genuinely
explains the first. Never run a find-and-replace over the character.

Vary construction. A writer reaches for one rhythm now and then. A page that
reaches for it fifteen times reads as one template applied over and over,
whatever punctuation it wears.

`tests/Arch/ConventionsTest.php` enforces this across `app/`, `packages/`,
`resources/`, `lang/`, `config/`, `database/`, `routes/`, and `bootstrap/`. One
exception is allowlisted: the standalone `'—'` string literal, used as a data
glyph for empty values in activity-log and custom-attribute diffs. Never as prose
punctuation.

One trap when rewriting: a colon is the natural replacement, but a bare `: `
inside an unquoted YAML front-matter value in
`packages/Documentation/resources/content` throws a ParseException that 500s
every help and docs page, not just that file. Use a period or a comma there.

## Record names

Copy calls a record what the product calls it: company, person, opportunity, task, note.
The glossary and the words it retired are in `architecture.md`, under Business language.

"People" is also the plain word for humans. A possessive in front of it reads as the
reader's own staff.

    Bad:  Relaticle brings your people, companies and sales pipeline together.
    Good: Relaticle keeps the people and companies you sell to in one CRM.

Say whose they are after the noun, or use the singular: "every company, person, and
opportunity". `tests/Arch/ConventionsTest.php` fails `your people` in published copy.

Give "people" one meaning per sentence. When the record and the humans who use the
product meet, the humans are "you" or "your team". No test reads for this.

## The assistant and the MCP server

The built-in assistant has a name, `config('chat.assistant_name')`. The first mention on a
page is "Rela, the built-in AI assistant". After that it is "Rela". "AI chat" is not a name
for it. External agents reach Relaticle through "the MCP server", and copy names Claude and
ChatGPT where there is room, because a buyer knows those and may not know MCP.

Pitch copy states no tool count and no field type count. It says what an agent or a team
can do. The MCP guide's tool reference is the one place that counts tools.

    Bad:  Explore the AI assistant and 39 MCP tools
    Good: Explore Rela and the MCP server for Claude and ChatGPT

`tests/Arch/ConventionsTest.php` fails "AI chat" in published copy, and fails the MCP guide
when its count differs from the tools `RelaticleServer` registers.
`packages/Cloud/tests/Feature/Marketing/PublicPagesTest.php` fails a marketing page that quotes a count.

## House style

- One idea per sentence. 25 words maximum. Active voice.
- Same term for the same thing every time. Lead with the answer.
- Cut every word that does no work. Write person to person, not corporate.
- No emojis in product copy, docs, or commits.

=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `pnpm run build` or ask the user to run `pnpm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Follow existing application Enum naming conventions.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== herd rules ===

# Laravel Herd

- The application is served by Laravel Herd at `https?://[kebab-case-project-dir].test`. Use the `get-absolute-url` tool to generate valid URLs. Never run commands to serve the site. It is always available.
- Use the `herd` CLI to manage services, PHP versions, and sites (e.g. `herd sites`, `herd services:start <service>`, `herd php:list`). Run `herd list` to discover all available commands.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

=== laravel/v13 rules ===

# Laravel 13

- Use `search-docs` for version-specific Laravel documentation and code examples before changes that depend on Laravel APIs or behavior.
- This project uses the streamlined Laravel 11+ structure: register middleware, exceptions, and routing in `bootstrap/app.php` and service providers in `bootstrap/providers.php`. There is no `app/Http/Kernel.php` or `app/Console/Kernel.php`, and commands in `app/Console/Commands/` auto-register.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

=== spatie/laravel-activitylog/core rules ===

## Activitylog

- `spatie/laravel-activitylog` logs model events and manual activities to a database table, with subjects, causers, tracked attribute changes, and custom properties.
- Always activate the `activitylog-development` skill when working with activity logging or any code that uses the `LogsActivity`, `CausesActivity`, or `HasActivity` traits, `LogOptions`, the `Activity` model, or the `activity()` helper.
- If the skill is unavailable, read `vendor/spatie/laravel-activitylog/resources/boost/skills/activitylog-development/SKILL.md` before making changes.

=== spatie/laravel-medialibrary/core rules ===

## Media Library

- `spatie/laravel-medialibrary` associates files with Eloquent models, with support for collections, conversions, and responsive images.
- Always activate the `medialibrary-development` skill when working with media uploads, conversions, collections, responsive images, or any code that uses the `HasMedia` interface or `InteractsWithMedia` trait.

=== spatie/guidelines-skills/core rules ===

# Project Coding Guidelines

- This codebase follows Spatie's coding guidelines.
- Always activate the `spatie-laravel-php` skill when writing, editing, reviewing, or formatting Laravel or PHP code.
- Always activate the `spatie-javascript` skill when writing, editing, reviewing, or formatting JavaScript or TypeScript code.
- Always activate the `spatie-version-control` skill when creating commits, branches, or managing Git operations.
- Always activate the `spatie-security` skill when configuring security, signing commits, reviewing authentication, or setting up servers and databases.

</laravel-boost-guidelines>
