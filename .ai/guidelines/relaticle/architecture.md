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
