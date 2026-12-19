# Enrichment Core Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use sdd-lean (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Grow enrichment from one LinkedIn link per person into the way a workspace fills its records. Lookups run on their own for every new and existing person and company, fill a fixed set of enriched attributes, and refresh every six months. AI autofill fills any attribute with four types. Every value shows its source in its edit history. All of it ships on one branch.

**Architecture:** One `enrichments` row per record, kind and target attribute carries every lookup and write. Each `EnrichmentKind` case resolves a handler that owns eligibility, lookup and self-saving rules. Created listeners and a one-time sweep queue rows. Enrichment has no page, action, REST endpoint, MCP tool or Rela tool of its own. A member meets it in the enriched attributes, the autofill form and a value's edit history. `TregClient` stays the only transport.

**Tech Stack:** Laravel on PHP 8.5, Filament 5, Livewire 4, Pest, laravel/ai, laravel/mcp, spatie/laravel-data, spatie/laravel-medialibrary, PostgreSQL, Horizon on Redis.

**Spec:** `docs/superpowers/specs/2026-12-17-enrichment-core-design.md`. Read it before any task. Section names below refer to it.

## Global Constraints

- `Relaticle\Enrichment` never uses `Relaticle\Chat` or `Relaticle\Cloud`. `Relaticle\CustomAttributes` never uses `App` and never names Enrichment. `tests/Arch/ArchTest.php` fails both.
- Actions are `final readonly` with one `execute()`, verb first, no `Action` suffix. A reusable read is a query class in `packages/Enrichment/src/Queries`, and `phpstan.neon` lists that folder.
- A method stays within 60 lines. Network calls go through `Http` and waits through `Sleep`.
- Migrations have `up()` only and no test. Each one is rehearsed on anonymized production data (`core.md`, Database), and a second `migrate` is a no-op.
- Every datetime is written from PHP `now()`. A date type is `CarbonImmutable`.
- Every user-facing string is a lang key, added to `en`, `de`, `es`, `fr` and `it` in the same commit.
- No em-dash anywhere. Record words are company, person, opportunity and custom attribute. The assistant is Rela.
- No reference product is named in code, tests, commits or the pull request.
- Never stored: a raw provider payload, a found email address, a found phone number.
- Tests go through a real entry point: a page, a table, the settings page, a record save, or a command. Tasks 1 to 12 also drove REST and MCP, and Task 13 moves those tests onto the internal actions and commands. No unit tests, no migration tests, no comments in tests.
- Every provider call in a test is faked with `Http::fake`. A live paid call needs the founder's yes. Two are planned: Task 9 step 1 and Task 12 step 1.
- Local runs are scoped: `php artisan test --compact <file>`. Never the whole suite.
- Before a push: `vendor/bin/pint --dirty --format agent`, `vendor/bin/rector --dry-run`, `vendor/bin/rector --config=rector-tests.php --dry-run`, `vendor/bin/phpstan analyse`, `composer test:lint`, `composer test:arch`. No push without the founder's yes.
- Commits are conventional and lowercase, authored as `manuk.minasyan1@gmail.com`, with no `Amp-Thread-ID` trailer. Read each back with `git log -1 --format='%ae %ce%n%B'`.
- A new case on `WriteSource`, `AiCreditType` or `ProposalEntity` is followed by a sweep of `packages/SystemAdmin` for `match` expressions over that enum.
- `/docs/*` is gitignored. This file and the spec are added with `git add -f`.

## Review Focus

1. A worker dies after the provider was paid and before the row was saved. The next run must send the same `Idempotency-Key` and pay nothing. Test in Task 2.
2. Two members press Run on the same rows at the same moment. One job per row is dispatched. Test in Task 2.
3. A member types a value while the lookup runs. The typed value stays, and the row's written list omits that field. Test in Task 5.
4. A record is deleted, or the member loses access, while its row is queued. The job ends the row as `failed` and sends nothing. Test in Task 2.
5. A mapped or AI attribute is switched off or deleted while rows wait. Nothing is written later, and no error reaches a member. Tests in Task 10 and Task 12.
6. A mailbox sync creates a thousand records at once. The allowance caps the matches, the rest wait for the month, and no record save waits on a lookup. Test in Task 15.
7. A refresh never overwrites a value a member edited or cleared, and never creates a company. Test in Task 18.

## File map

| Path | Holds |
|---|---|
| `packages/Enrichment/src/Models/Enrichment.php` | The row. Workspace scoped, encrypted candidates, profile and written list |
| `packages/Enrichment/src/Contracts/Kind.php`, `src/Kinds/*` | One handler per kind: `PeopleLinkedIn`, `CompanyProfile`, `AttributesAutofill` |
| `packages/Enrichment/src/Enums/*` | `EnrichmentKind`, `EnrichmentStatus`, `EnrichmentOperation`, `TregEndpoint`, `EnrichmentField`, `EmployeeRange` |
| `packages/Enrichment/src/Actions/*` | `HandleEnrichment`, `RequestEnrichments`, `RunEnrichments`, `WriteEnrichedValues`, `StoreEnrichedImage`, `CreateEnrichedAttributes`, `RunAutofill` and the settings actions |
| `packages/Enrichment/src/Jobs/*` | `LookUpEnrichment` (one row), `FillMappedAttribute` (late mapping) |
| `packages/Enrichment/src/Queries/*` | `EnrichmentsQuery`, `RecordFactsQuery` |
| `packages/Enrichment/src/Console/Commands/*` | `enrichment:run`, `enrichment:prune`, `enrichment:sweep`, `enrichment:refresh` |
| `packages/Enrichment/src/Filament/*` | `AutofillFormSection`, `AutofillActions` |
| `packages/CustomAttributes/src/Filament/Integration/*` | The Enriched badge, the bolt and AI headers, the value menu and the edit history popover |
| `packages/Enrichment/src/{EnrichmentGate,Suppressions,EnrichmentUsage,DailyBudget,TregClient}.php` | Gate, block digests, monthly matches, the install's daily budget, the transport |
| `tests/Feature/Enrichment/*`, `tests/Feature/CustomAttributes/EditHistoryTest.php`, `tests/Browser/CRM/EditHistoryTest.php` | One test file per stage, named in each task |

The pilot's class names go in Task 2. `LinkedInPilot` splits into `EnrichmentGate` and `Suppressions`. `LinkedInUsage` becomes `EnrichmentUsage` and `DailyBudget`. `LinkedInDiscovery` moves into the `PeopleLinkedIn` kind. `LinkedInReview`, `LinkedInSuggestion`, `RequestEnrichment`, `RunLinkedInLookup`, `SaveLinkedInProfile` and `EnrichPersonAction` are deleted.

---

### Task 1: One transport that pays once (stage 1)

**Files:**
- Create: `packages/Enrichment/src/Enums/TregEndpoint.php`, `src/DailyBudget.php`, `src/Exceptions/RateLimited.php`, `src/Exceptions/BudgetSpent.php`
- Create: a migration for `enrichment_spend` (`day` date primary key, `spent_micro` bigInteger default 0)
- Modify: `packages/Enrichment/src/TregClient.php:37-88`, `src/EnrichmentServiceProvider.php:23-30`, `src/LinkedInUsage.php`, `src/Actions/RunLinkedInLookup.php:45`
- Test: `tests/Feature/Enrichment/LinkedInEnrichmentTest.php`

**Interfaces:**
- Produces:

```php
enum TregEndpoint: string
{
    public function method(): string;                    // 'GET' or 'POST'
    public function ceilingMicro(array $params = []): int;
    public function recipient(): string;                 // 'GetLeads via Treg'
    public function url(): string;                       // https://treg.to/call/{value}
    /** @return list<string> the settings URL and one pattern per case */
    public static function allowList(): array;
}

final readonly class DailyBudget
{
    public function reserve(int $micro, int $capMicro): bool;
    public function settle(int $reserved, int $charged): void;
}

// TregClient
public function request(TregEndpoint $endpoint, array $params, int $deadline, string $key): ?array;
```

| Case | Value | Method | Ceiling (micro USD) | Recipient |
|---|---|---|---|---|
| `GetLeadsPerson` | `getleadsio.people.enrich.from_email` | POST | 855 | GetLeads via Treg |
| `DescovoIdentity` | `descovo.people.identity.resolve` | POST | 19,800 lite, 39,600 standard | Descovo via Treg |
| `SerperSearch` | `serper.web.search` | POST | 1,000 | Serper via Treg |
| `HarvestProfile` | `harvestapi.linkedin.user.profile.main` | GET | 4,000 | HarvestAPI via Treg |
| `GetLeadsCompany` | `getleadsio.companies.enrich` | GET | 900 | GetLeads via Treg |
| `Crawl4AiCompany` | `crawl4ai.companies.enrich` | GET | 740 | Crawl4AI via Treg |
| `HarvestCompany` | `harvestapi.linkedin.company.profile` | GET | 4,000 | HarvestAPI via Treg |

The ceilings are Treg's catalog prices on 2026-12-17. The pilot's two older HarvestAPI endpoints keep a case each until Task 4 removes them.

Treg's own guide (`treg.to/skill.md`, read 2026-12-17) fixes the retry contract. The header is `Idempotency-Key`. A replay answers with `X-Treg-Idempotent-Replay: true` and `X-Treg-Cost-Micro: 0`. HTTP 409 means the first call still runs. HTTP 410 means it was charged and the answer was not kept. HTTP 422 means the key was reused with a different body. A key lasts 24 hours.

- [ ] **Step 1: Write the failing tests** in `LinkedInEnrichmentTest.php`:
  - `it('sends an idempotency key and adds nothing to the daily spend on a replay')`: every faked request carries `Idempotency-Key`. A replay answer leaves `enrichment_spend.spent_micro` unchanged.
  - `it('stops on a rate limit without spending')`: a 429 with `retry_after_s: 30` leaves `spent_micro` at 0 and sends no second request.
  - `it('counts the daily cap once for the install')`: cap 100,000. Workspace A spends 80,000. Workspace B's Standard call (39,600) is not sent.
  - `it('lets production reach every endpoint in the enum and nothing else')`: with the app in production, each case's URL passes the `enrichment.http` factory and `https://treg.to/call/unknown.endpoint` throws.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Enrichment/LinkedInEnrichmentTest.php`. Expected: the four new tests FAIL.
- [ ] **Step 3: Implement.** `request()` reserves the ceiling through `DailyBudget` and throws `BudgetSpent` on a refusal. It throws `RateLimited(int $retryAfter)` on 429 and 409, and keeps the 451 `DomainException('restricted')`. It settles the charge from `X-Treg-Cost-Micro`. `LinkedInUsage` loses its daily half. The provider builds its production allow-list from `TregEndpoint::allowList()`.
- [ ] **Step 4: Run** the same file. Expected: PASS, including the 35 existing tests.
- [ ] **Step 5: Commit** `feat(enrichment): pay each provider call once and cap spend per install`.

### Task 2: Rows, lists and one job per row (stage 1)

**Files:**
- Create: a migration that creates `enrichments` and drops `linkedin_approvals`
- Create: `src/Models/Enrichment.php`, `database/factories/EnrichmentFactory.php`, `src/Enums/EnrichmentStatus.php`, `src/Contracts/Kind.php`, `src/Kinds/PeopleLinkedIn.php`, `src/Data/Candidate.php`, `src/Data/LookupOutcome.php`, `src/Actions/{RequestEnrichments,RunEnrichments,ApplyEnrichments,DismissEnrichments}.php`, `src/Jobs/LookUpEnrichment.php`, `src/Queries/EnrichmentsQuery.php`, `src/Filament/EnrichAction.php`, `src/EnrichmentGate.php`, `src/Suppressions.php`, all under `packages/Enrichment`
- Create: `app/Mcp/Tools/Enrichment/ListEnrichmentsTool.php`
- Delete: the pilot classes named under File map
- Modify: `src/Actions/HandleEnrichment.php`, `src/Enums/{EnrichmentOperation,EnrichmentKind}.php`, `src/Http/Controllers/EnrichmentController.php`, `routes/api.php`, `src/EnrichmentAccess.php`, `src/ProtectLinkedInEdits.php`, the five lang files
- Modify: `app/Mcp/Tools/Enrichment/*`, `app/Mcp/Tools/Concerns/HandlesEnrichment.php`, `app/Mcp/Servers/RelaticleServer.php:161`, `app/Filament/Resources/PeopleResource/Pages/ViewPeople.php:54`, `packages/Documentation/src/Facts/CoreFacts.php:188-204`, the MCP guide's "provides N tools" line (`ConventionsTest.php:1188` reads it), `phpstan.neon:126`
- Test: `tests/Feature/Enrichment/LinkedInEnrichmentTest.php` (rewritten onto rows), `tests/Feature/Enrichment/LinkedInEditConflictTest.php`, new `tests/Feature/Enrichment/EnrichmentApiTest.php`

**`enrichments` columns:** `id` ulid primary. `workspace_id` foreign, cascade. `record_type` string and `record_id` ulid. `kind` string. `custom_attribute_id` nullable foreign, cascade. `status` string. `source` string. `requested_by` nullable foreign to `users`, null on delete. `inputs_fingerprint` char(64) nullable. `attempt` smallInteger default 0. `candidates`, `profile`, `written` text nullable, cast `encrypted:array`. `dismissed` jsonb nullable (digests of dismissed profile URLs). `error` string nullable. `lookups` smallInteger default 0. `cost_micro` bigInteger default 0. `looked_up_at` timestamp nullable. Timestamps. Unique on `record_type`, `record_id`, `kind`, `custom_attribute_id` with nulls not distinct. Index on `workspace_id`, `kind`, `status`.

**Interfaces:**
- Consumes: `TregClient::request()`, `TregEndpoint`, `RateLimited`, `BudgetSpent` (Task 1).
- Produces:

```php
enum EnrichmentStatus: string
{
    // pending, queued, running, review, applied, dismissed, no_match, failed, restricted, expired
    public function runnable(): bool;   // pending, failed, expired
}

interface Kind
{
    /** Null means the record is skipped and nothing is sent. */
    public function inputs(User $actor, Model $record, bool $automatic = false): ?LookupInputs;

    /** @return array{recipients: list<string>, ceiling_micro: int, credits: int} */
    public function preview(LookupInputs $inputs): array;

    public function lookup(Enrichment $row, Model $record, LookupInputs $inputs, int $deadline): LookupOutcome;

    /** @return array<string, string> target => the rule that lets it save without a member */
    public function selfSaving(Model $record, Candidate $candidate): array;
}

final readonly class Candidate   // id, values (target => value), profile (stored fields), evidence
final readonly class LookupOutcome   // status, candidates, matched

// EnrichmentKind
public function handler(): Kind;
public function model(): string;   // class-string<Model>

// Enrichment
public function callKey(TregEndpoint $endpoint, int $n = 0): string;   // sha256 of id, fingerprint, attempt, endpoint, n

// Actions. Every list holds 1 to 50 items, and every result item carries its own `error` code.
RequestEnrichments::execute(User $user, EnrichmentKind $kind, array $recordIds, CreationSource $source, ?string $attributeId = null): array;
RunEnrichments::execute(User $user, array $ids, bool $again = false): array;
ApplyEnrichments::execute(User $user, array $items): array;   // item: id, candidate_id?, fields?, company?
DismissEnrichments::execute(User $user, array $ids): array;
HandleEnrichment::execute(User $user, EnrichmentOperation $operation, array $input, CreationSource $source): array;

EnrichmentsQuery::paginate(User $user, string $workspaceId, ?EnrichmentStatus $status = null, ?EnrichmentKind $kind = null, int $perPage = 25): LengthAwarePaginator;

// Carried over from LinkedInPilot with the same bodies.
EnrichmentGate::configured(): bool;
EnrichmentGate::allowance(?string $workspaceId, ?User $member = null): int;
Suppressions::suppress(?string ...$values): void;
Suppressions::suppressed(?string ...$values): bool;
```

A plain run takes `pending`, `failed` and `expired` rows. With `again: true`, sent only for a member's explicit ask on one record, it also takes `dismissed`, `no_match` and `applied` rows. A `restricted` row never runs. `linkedin_usage` and `linkedin_suppressions` keep their table names.

Per-item `error` codes: `not_found`, `not_eligible`, `forbidden`, `allowance`, `restricted`, `stale`, `record_missing`.

REST after this task: `POST /v1/enrichments` (`kind`, `record_ids[]`), `POST /v1/enrichments/run` (`ids[]`), `POST /v1/enrichments/apply` (`items[]`), `POST /v1/enrichments/dismiss` (`ids[]`), `GET /v1/enrichments` (`status`, `kind`), `GET /v1/enrichments/{id}`. Row ids are ULIDs. MCP gains `list-enrichments-tool`.

In this task the `PeopleLinkedIn` kind keeps the pilot's chain and saves nothing by itself. Task 4 and Task 5 change both.

- [ ] **Step 1: Write the failing tests.** Rewrite the pilot tests onto rows, keeping each behavior. Add:
  - `it('answers each record with its own result')`: three ids, one from another workspace. Item 2 has `error: not_found`, the others are `pending`, and nothing is sent.
  - `it('returns the same row for a second request')`.
  - `it('refuses more than 50 records')`: 422 on REST, an error on MCP.
  - `it('dispatches one job per row and none on a second run')`: `Queue::fake()`, `LookUpEnrichment` pushed once per row on `imports`.
  - `it('sends the same key when a row runs again after a lost save')`: both requests carry an equal `Idempotency-Key`.
  - `it('asks for a new key after the provider lost a paid answer')`: a 410 marks the row `failed`, and the next run sends a different key.
  - `it('ends a queued row without a call when its person is gone or its member lost access')`: dataset of two, `failed`, `Http::assertNothingSent()`.
  - `it('returns a rate limited row to the queue')`: status `queued`.
  - `it('lets another member save a match')`: member B applies the row member A ran.
  - `it('runs a missed row again only after its inputs change')` and `it('never suggests a dismissed profile again')`.
  - `it('runs a dismissed row again only when a member asks')`: a list run skips it, and `again: true` queues it.
  - `it('runs from the record page without a token and refuses a token without the permission')`.
  - `it('lists rows by status')` on REST and MCP.
- [ ] **Step 2: Run** the three files. Expected: FAIL on missing classes.
- [ ] **Step 3: Implement.** `RunEnrichments` moves runnable rows to `queued` with one conditional update and dispatches only the rows it moved. `LookUpEnrichment` carries `#[Tries(1)]`, `#[Timeout(180)]`, a 150 s HTTP deadline and `BindWorkspace` for the row's workspace. It acts as `requested_by` and rechecks `EnrichmentAccess::offered()` before each provider call. The row stores `CurrentSource::get()` at request time. The token check moves from `HandleEnrichment` into the REST middleware and `HandlesEnrichment`. `EnrichAction` calls `HandleEnrichment` and polls its row while it is `queued` or `running`.
- [ ] **Step 4: Run** the three files, then `RELATICLE_CLOUD=false php artisan test --compact tests/Feature/Documentation/ApiDocumentationGenerationTest.php` and `composer test:arch`. Expected: PASS.
- [ ] **Step 5: Rehearse this migration and Task 1's** on anonymized production data. Confirm `linkedin_approvals` held zero rows and a second `migrate` does nothing.
- [ ] **Step 6: Commit** in three:
  - `feat(enrichment): store every lookup in an enrichments row`
  - `feat(enrichment): take lists on every operation`
  - `refactor(enrichment): run the record action through the shared handler`

### Task 3: The allowance counts matches, and queued rows resume (stage 1)

**Files:**
- Create: `packages/Enrichment/src/EnrichmentUsage.php`, `src/Console/Commands/RunQueuedEnrichmentsCommand.php`
- Delete: `packages/Enrichment/src/LinkedInUsage.php`
- Modify: `bootstrap/app.php:382` (hourly `enrichment:run`), `src/Actions/{RequestEnrichments,RunEnrichments}.php`, `src/Jobs/LookUpEnrichment.php`
- Test: `tests/Feature/Enrichment/LinkedInEnrichmentTest.php`

**Interfaces:**
- Produces: `EnrichmentUsage::for(string $workspaceId): self`, `remaining(): int`, `reserve(): bool`, `release(): void`.

`linkedin_usage.attempts` keeps its name and now counts matches. HQ's count for the current month carries over as it stands.

**Carried over from the Task 2 review:**
- `enrichment:run` also dispatches every `queued` row and fails a row left `running` for more than 10 minutes. A lost job otherwise strands its row. Test: `it('recovers a row whose job was lost')`.
- A stale review reopens before the spent-allowance return in `RequestEnrichments::one()`, so the item reads `allowance` and not `stale`.
- A retry with the same key charges the allowance once. Assert it in the same-key test in `EnrichmentApiTest.php`.
- Pin the recheck before the first provider call. A member who lost access after the reservation sends nothing, and the match is released.

- [ ] **Step 1: Write the failing tests:**
  - `it('charges the allowance for a match and nothing for a miss')`: remaining goes 500 to 499 on a match and stays 500 on a miss.
  - `it('never runs more rows than the allowance has left')`: 2 left, 3 rows. Two are `queued`, one stays `pending` with `error: allowance`.
  - `it('refuses a request once the allowance is spent')`.
  - `it('queues a row the daily cap cannot pay and runs it the next day')`: `BudgetSpent` gives `queued`. After `travelTo` the next UTC day, `enrichment:run` dispatches it.
  - `it('expires a row nobody ran within 7 days and runs it again on request')`.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement.** `RunEnrichments` reserves one match per row before dispatch. The job releases it on a miss, a failure or a restriction. `enrichment:run` expires `pending` rows older than 7 days, then dispatches `queued` rows.
- [ ] **Step 4: Run** the file. Expected: PASS.
- [ ] **Step 5: Commit** `feat(enrichment): count matches against the allowance and resume queued rows`.

### Task 4: The people chain and who is eligible (stage 2)

**Files:**
- Modify: `packages/Enrichment/src/Kinds/PeopleLinkedIn.php`, `src/Data/LookupInputs.php`, `src/Enums/TregEndpoint.php` (the two pilot cases go), `src/TregClient.php` (one parser per endpoint)
- Test: `tests/Feature/Enrichment/LinkedInEnrichmentTest.php`

**Interfaces:**
- Produces: `LookupInputs` with `emails` (list, individual addresses only), `linkedin`, `name`, `company`, `domain` and `fingerprint()`.

The chain, in order:

1. An existing LinkedIn link: one `HarvestProfile` call, no search.
2. Each individual address in turn: `GetLeadsPerson`, then `DescovoIdentity` lite, then standard. The first hit ends the search.
3. The name search, `SerperSearch` with `site:linkedin.com/in`, in two cases. A full name when every address missed. A full name plus a company when no individual address exists.
4. One `HarvestProfile` call per match. A name search keeps its top three results and profiles each (my call), because the review card needs a title and an employer.

A role address such as `info@` is never sent. A person with nothing else is skipped with `not_eligible`. With `automatic: true`, the no-address name search never runs.

Preview ceiling per person: 855 + 39,600 + 4,000 micro USD. A name search adds 1,000 + 2 x 4,000.

**Carried over from the Task 2 review:**
- HTTP 422 from the gateway is handled like 410 (`AnswerLost`). A profile call's key uses the profile URL, not its position in a list.
- The inputs fingerprint is compared under every key in `Crypt::getAllKeys()`, as `Suppressions::digests()` does. Without it, an `APP_KEY` rotation discards every waiting review and reopens every `no_match` row.
- A 410 bumps `attempt`, so the earlier paid steps of that row are paid again. That is one Lite call and is accepted.

- [ ] **Step 1: Write the failing tests:**
  - `it('asks the three email providers in order and stops at the first hit')`: assert the recorded request order.
  - `it('tries the second address when the first misses everywhere')`.
  - `it('makes one profile call for a person who already has a link')`.
  - `it('searches by name after every address missed')` and `it('searches by name and company without an address')`.
  - `it('never sends a role address')`: dataset `info@`, `sales@`, `support@`. Nothing is sent, and the item reads `not_eligible`.
  - `it('previews the recipients and the cost ceiling')`: 44,455 with an address, 53,455 with a name search.
  - Keep the pilot tests for opt-outs, restrictions and ambiguous answers green.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement** `inputs()`, `preview()` and `lookup()` on the kind. Each call takes `$row->callKey($endpoint, $n)`, where `$n` is the address or candidate index.
- [ ] **Step 4: Run** the file. Expected: PASS.
- [ ] **Step 5: Commit** `feat(enrichment): find a person through the full provider chain`.

### Task 5: Each field decides for itself (stage 2)

**Files:**
- Create: `packages/Enrichment/src/Actions/WriteEnrichedValues.php`, `src/Enums/EnrichmentField.php` (the eleven person fields)
- Modify: `src/Kinds/PeopleLinkedIn.php` (`selfSaving()`), `src/Actions/ApplyEnrichments.php`, `src/Jobs/LookUpEnrichment.php`
- Rename: `src/ProtectLinkedInEdits.php` to `src/ProtectEnrichedEdits.php`. It now guards every attribute the row wrote
- Test: `tests/Feature/Enrichment/LinkedInEnrichmentTest.php`, `LinkedInEditConflictTest.php`

**Interfaces:**
- Produces:

```php
// Writes only empty targets, never one already in the row's written list, and appends {target, before, after, rule, at}.
WriteEnrichedValues::execute(User $actor, Enrichment $row, Model $record, Candidate $candidate, array $targets): array;
```

Person targets: `linkedin`, `photo`, `job_title`, `name`, `company`. Stored profile fields: headline, about, city, region, country, employer, employer URL, employer domain, job start date, seniority, connections.

| Target | Written when | Saves itself on |
|---|---|---|
| `linkedin` | the attribute is empty | name evidence |
| `photo` | a photo came back (Task 6 stores it) | name evidence |
| `name` | the current name contains `@` | name evidence |
| `job_title` | the attribute is empty | name evidence and an agreeing employer |
| `company` | the person has none and the match is exact | name evidence and an agreeing employer |

Name evidence: the person's full name equals the profile's first and last name. Or the profile's last name, four letters or longer, appears before the `@`. The employer agrees when its domain is the address's domain or one of the company's domains, never a free-mail domain. Or its LinkedIn URL is the company's. Or the two names are equal ignoring case and punctuation. A name-search match always waits. An exact company match is the employer's LinkedIn URL on a company, then its domain through `CompanyDomainMatcher`. Creating a company always waits.

Keep the name-evidence check in one method. The spec's looser rule replaces it if more than half of HQ's first matches wait.

**Carried over from the Task 4 review:**
- A candidate built from the finder's data, because the profile call found nothing or answered for another profile, gets its own evidence key in five locales. `selfSaving()` returns nothing for it.
- On the link path, a profile that answers under another slug is shown under the saved link. It gets an evidence key and never saves itself.
- `apply` on a person whose link attribute already holds a value marks the row `applied` and writes nothing, and the record page still says the link was saved. The written list drives that message. A repeated apply answers `applied`, not `stale`.
- A Descovo hit whose URL cannot be read fails the row (`TregClient.php:163`). Make it a miss, as GetLeads does, so the next address and the name search run.
- Role addresses still sent: a prefixed role word (`customer-support@`), a suffix of three letters or more (`sales-emea@`) and `do_not_reply@`. Refuse the first and the last. The suffix form stays, because `sales.lee@` is a person.

- [ ] **Step 1: Check** that `CompanyDomainMatcher::firstMatching()` works with the email feature flag off. If it does not, move the class to `app/Support` in its own commit.
- [ ] **Step 2: Write the failing tests:**
  - `it('saves the link and name on a name match and waits on a conflict')`.
  - `it('accepts a last name of four letters before the @ and not three')`.
  - `it('saves the job title only when the employer agrees')`: dataset of domain, LinkedIn URL, equal name, free-mail domain (waits), nothing to compare (waits).
  - `it('replaces a name only while it is an address')`.
  - `it('links a company on an exact match and never on a name alone')`.
  - `it('creates a company only after review')`: `apply` with `company: {action: create}` goes through `CreateCompany`.
  - `it('holds every field of a name search match for review')`.
  - `it('keeps a value typed while the lookup ran')`: the title typed mid-run stays, and `written` has no `job_title`.
  - `it('stays in review while a field waits and saves one field on request')`: `apply` with `fields: ['job_title']`.
  - `it('never refills a field a member cleared')`.
  - `it('stores eleven profile fields and nothing else')`: the decrypted keys equal the list. No email, phone or payload key exists.
- [ ] **Step 3: Run** both files. Expected: FAIL.
- [ ] **Step 4: Implement.** The job calls `selfSaving()`, writes those targets, and sets `review` or `applied`. Attribute writes run inside `CustomAttributes::writing()`. Task 10 changes their source.
- [ ] **Step 5: Run** both files. Expected: PASS.
- [ ] **Step 6: Commit** `feat(enrichment): save each person field on its own evidence`.

### Task 6: The photo (stage 2)

**Files:**
- Create: `packages/Enrichment/src/Actions/StoreEnrichedImage.php`
- Modify: `src/Actions/WriteEnrichedValues.php`, `ShowPersonAvatarController` (route `people.avatar`, `routes/web.php:162`)
- Test: `tests/Feature/Enrichment/LinkedInEnrichmentTest.php`

**Interfaces:**
- Produces: `StoreEnrichedImage::execute(HasMedia $record, string $collection, string $url): bool`. Task 9 reuses it for a company logo.

Rules: host `media.licdn.com` only, through `SsrfGuard::guard()`, no redirects, 1 MB cap, 10 s limit, and JPEG, PNG or WebP by sniffed content.

- [ ] **Step 1: Write the failing tests:**
  - `it('refuses a photo it cannot trust')`: dataset of another host, a redirect, 1 MB plus one byte, a GIF, and HTML sent as `image/jpeg`. No media is stored.
  - `it('saves the other fields when the photo fails')`.
  - `it('serves the avatar as a private day-long cache')`: the header is `private, max-age=86400, immutable`.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement** the action and the header.
- [ ] **Step 4: Run** the file. Expected: PASS.
- [ ] **Step 5: Commit** `feat(enrichment): store a private copy of the profile photo`.

### Task 7: The Enrichment page and the record card (stage 2)

**Files:**
- Create: `packages/Enrichment/src/Filament/Pages/EnrichmentPage.php`, `resources/views/filament/pages/enrichment.blade.php`
- Modify: `app/Providers/Filament/AppPanelProvider.php:557` (discover the package's pages), `src/Filament/EnrichAction.php`, the five lang files
- Test: new `tests/Feature/Enrichment/EnrichmentPageTest.php`

**Interfaces:**
- Consumes: `HandleEnrichment`, `EnrichmentsQuery`, `EnrichmentUsage::remaining()`.
- Produces: a page with People and Companies tabs. Task 9, Task 10 and Task 13 add sections to it.

**Carried over from the Task 2 review:**
- Compute `inputs()` once per row in `HandleEnrichment::item()` and `RequestEnrichments::one()`. A list of 100 rows runs over a thousand queries today.
- A `review` row whose inputs are now null, such as a link typed by hand, reads `stale` and can only be dismissed. The review list says so.
- The record card and its polling modal were not walked in a browser in Task 2. Step 5 covers them.

- [ ] **Step 1: Write the failing tests:**
  - `it('hides the page from a workspace without an allowance')`: no navigation item, and the URL answers 403.
  - `it('shows how many people qualify and the cost ceiling before a run')`.
  - `it('queues the eligible people on confirm')`: one job per person, role-address people skipped.
  - `it('saves and dismisses a match from the review list')`.
  - `it('shows the matches left this month')` and `it('shows an empty state with nothing to review')`.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement.** A run over more than 50 people is sent to `HandleEnrichment` in chunks of 50.
- [ ] **Step 4: Run** the file. Expected: PASS.
- [ ] **Step 5: Walk it** with agent-browser, then in WebKit: light, dark and 390 px wide, with matches and with none. Inspect each screenshot.
- [ ] **Step 6: Commit** `feat(enrichment): add the enrichment page with a review list`.

### Task 8: Removal and retention (stage 3)

**Files:**
- Create: `packages/Enrichment/src/Actions/RemoveEnrichedData.php`, `src/Console/Commands/PruneEnrichmentsCommand.php`
- Modify: `src/Filament/EnrichAction.php` (the remove action), `src/EnrichmentServiceProvider.php` (permanent delete listener), `bootstrap/app.php:382` (daily `enrichment:prune`)
- Test: new `tests/Feature/Enrichment/EnrichmentRemovalTest.php`

**Interfaces:**
- Produces: `RemoveEnrichedData::execute(User $user, Model $record): void`.

- [ ] **Step 1: Write the failing tests:**
  - `it('undoes what enrichment wrote and keeps what a member retyped')`: the name returns to the address it replaced. A retyped title stays.
  - `it('deletes the photo, the profile and any waiting match')`, and the row reads `restricted`.
  - `it('blocks the person by id, every address and the profile link, never the name')`: a later request answers `restricted` and sends nothing. The same address on a second record is blocked too.
  - `it('removes the photo and the row on a permanent delete and keeps the block')`.
  - `it('clears a stored profile 12 months after its lookup')`: `travelTo`, then `enrichment:prune`. The written list stays.
  - `it('expires a review left waiting for 30 days')`: the candidates are gone.
  - `it('keeps the row while the record exists')`.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the file. Expected: PASS.
- [ ] **Step 5: Commit** `feat(enrichment): remove enriched data and clear it on a schedule`.

### Task 9: Companies (stage 4)

**Files:**
- Create: `packages/Enrichment/src/Kinds/CompanyProfile.php`, `src/Enums/EmployeeRange.php`
- Modify: `src/Enums/EnrichmentKind.php` (`CompaniesProfile = 'companies.profile'`), `src/Enums/EnrichmentField.php` (twelve company fields), `config/enrichment.php` (`shared_hosts`), `src/Filament/Pages/EnrichmentPage.php`, `app/Filament/Resources/CompanyResource/Pages/ViewCompany.php`, `src/Actions/RemoveEnrichedData.php`
- Test: new `tests/Feature/Enrichment/CompanyEnrichmentTest.php`

**Interfaces:**
- Consumes: `Kind`, `WriteEnrichedValues`, `StoreEnrichedImage`.
- Produces: `EmployeeRange::fromProvider(string|int|null $value): ?self` with eight cases: 1-10, 11-50, 51-200, 201-500, 501-1,000, 1,001-5,000, 5,001-10,000, 10,001+.

A company is eligible with a domain or a LinkedIn link, never a name alone. Free-mail domains and `enrichment.shared_hosts` are refused. The starter list is `github.io`, `wixsite.com`, `wordpress.com`, `blogspot.com`, `notion.site`, `webflow.io`, `carrd.co`, `substack.com` and `sites.google.com` (my call). The chain is `GetLeadsCompany`, `Crawl4AiCompany` on a miss, then one `HarvestCompany` call. A finder's answer counts only when it echoes the domain asked. Targets: `linkedin` when empty, `name` while it equals the domain label, `logo` when the favicon job found none. Nothing waits for review.

**Carried over from the Task 4 review:**
- `TregClient` has no parser for the three company endpoints. A call to one is paid and settled, then throws. Add the parsers before the first call.
- A 422 bumps `attempt` whatever its body says. Read the gateway's error code first, so a rejected body cannot pay the earlier steps again on each run.

- [x] **Step 1: Ask the founder** for one live `HarvestCompany` call ($0.004) to see whether it returns the founded year. If it does not, the founded year comes from Crawl4AI.
  - Done 2026-12-18 with his yes: `universalName=stripe`, charged $0.001, Treg call `01a287e63d04772b99950665dfb924bc`. The founded year comes from HarvestAPI, so Crawl4AI is not needed for it.
  - The query parameter is `universalName` (the slug after `/company/`), not a URL. The answer sits under `element`.
  - Shapes: `foundedOn` is `{year: 2010, month: null, day: null}`. `employeeCount` is an integer (17109). `employeeCountRange` is `{start: 5001, end: 10000}`, which `EmployeeRange::fromProvider` must also accept. `logo` is a `media.licdn.com` URL, so `StoreEnrichedImage` takes it as is. `linkedinUrl` ends with a slash. `website`, `tagline`, `description`, `industries[].name`, `specialities` and `locations[]` (with a `headquarter` flag and a `parsed` block) are present.
  - A test fixture must copy these shapes, never a guessed one.
- [ ] **Step 2: Write the failing tests:**
  - `it('asks the second finder only after the first misses')` and `it('treats an answer for another domain as a miss')`.
  - `it('refuses a free-mail or shared-host domain and a company with only a name')`.
  - `it('writes the link when empty and the name only while it is the domain label')`.
  - `it('keeps a name that differs only by letter case')`.
  - `it('stores the logo only when the company has none')`.
  - `it('normalizes employee counts')`: dataset `"1 to 10"` to 1-10, `"11-50 employees"` to 11-50, `3` to 1-10, `5000` to 1,001-5,000, `10001` to 10,001+, `null` to null.
  - `it('stores twelve profile fields and nothing else')`.
  - `it('removes enriched company data without a block')`.
  - `it('takes companies over REST and MCP')`.
- [ ] **Step 3: Run** the file. Expected: FAIL.
- [ ] **Step 4: Implement.**
- [ ] **Step 5: Run** the file and `EnrichmentPageTest.php`. Expected: PASS.
- [ ] **Step 6: Walk** the company card and the Companies tab in Chromium and WebKit.
- [ ] **Step 7: Commit** `feat(enrichment): fill a company from its domain`.

### Task 10: Mapping (stage 5)

**Files:**
- Modify: `packages/CustomAttributes/src/CustomAttributes.php:226` (one hook), `packages/CustomAttributes/src/Filament/Management/Schemas/FieldForm.php:578`, `packages/CustomAttributes/src/Enums/WriteSource.php` (`Enrichment = 'enrichment'`), the package's five lang files under `relationships.sources`
- Modify: `app/Support/CustomAttributeSettingsSchema.php` (`rules()`, `current()`, `apply()`, `label()`, `displayValue()`)
- Create: `packages/Enrichment/src/Data/AutofillSetting.php`, `src/Filament/AutofillFormSection.php`, `src/Actions/FillMappedAttributes.php`, `src/Actions/AddEnrichedAttribute.php`, `src/Jobs/FillMappedAttribute.php`
- Modify: `src/Enums/EnrichmentField.php`, `src/Actions/WriteEnrichedValues.php` (source becomes `WriteSource::Enrichment`), `src/Jobs/LookUpEnrichment.php`, `src/Filament/Pages/EnrichmentPage.php` ("Fields you can add"), `src/EnrichmentServiceProvider.php`
- Test: new `tests/Feature/Enrichment/AttributeMappingTest.php`

**Interfaces:**
- Produces:

```php
// CustomAttributes. The package stores the setting and never reads it.
public static function registerFieldFormSection(Closure $callback): void;   // fn (): list<Component>

// settings.additional['autofill']: {mode: off|enrichment|ai, field?: string, prompt?: string, web?: bool}
AutofillSetting::fromAdditional(array $additional): self;

// EnrichmentField
public function kind(): EnrichmentKind;
/** @return list<CustomAttributeType> */
public function attributeTypes(): array;

FillMappedAttributes::execute(Enrichment $row, Model $record): void;   // no provider call
AddEnrichedAttribute::execute(User $user, EnrichmentField $field): CustomAttribute;   // through CreateCustomAttribute
```

Accepted types: employee range is a select seeded with the eight ranges. Specialities are tags. Employee count, founded year, followers and connections are numbers. Job start date is a date. Employer URL is a link. About and description are a textarea or text. Every other field is text.

- [ ] **Step 1: Write the failing tests:**
  - `it('offers From enrichment only with an allowance')`.
  - `it('refuses a field the attribute type cannot hold')`: employee range on a text attribute fails validation.
  - `it('sets the source over REST')`, then run `tests/Feature/CRM/SurfaceParityTest.php`.
  - `it('fills a mapped attribute once and stamps it')`: the value's `source` is `enrichment`.
  - `it('never overwrites a typed value and never refills a cleared one')`.
  - `it('fills a mapping added later from the stored profile without a call')`: `Http::assertNothingSent()`.
  - `it('adds a matching attribute in one click')`: right type, source set, eight options for employee range, and `FieldsManage` required.
  - `it('writes nothing after a mapping is switched off or its attribute deleted')`: dataset of two, with a row still queued.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement.** A saved mapping dispatches `FillMappedAttribute` on `imports`. The lookup job calls `FillMappedAttributes` after it stores a profile.
- [ ] **Step 4: Run** the file and `composer test:arch`. Expected: PASS, and CustomAttributes names nothing from Enrichment.
- [ ] **Step 5: Walk** the attribute form in Chromium and WebKit, light and dark.
- [ ] **Step 6: Commit** `feat(enrichment): map stored fields into custom attributes`.

### Task 11: The marker (stage 6)

**Files:**
- Modify: `resources/css/theme.css` (one semantic token, `enriched`), `packages/CustomAttributes/src/Filament/Integration/Factories/FieldInfolistsFactory.php:28`, `FieldColumnFactory.php:30`, the package's five lang files
- Modify: `ViewPeople.php` and `ViewCompany.php` (name, company, photo and logo, read from the row's written list)
- Test: new `tests/Feature/Enrichment/EnrichedMarkerTest.php`

**Interfaces:**
- Consumes: a value's `source` and `updated_at`, `WriteSource::Enrichment`, `WriteSource::Ai`, the row's `written` list.

- [ ] **Step 1: Write the failing tests:**
  - `it('marks an enriched value with its source and date')`: after `travelTo('2026-12-12 10:00:00')`, a `[data-enriched="enrichment"]` hook carries the 12 Dec date.
  - `it('marks a value filled by AI')`: `[data-enriched="ai_inferred"]`, also for a value Rela wrote.
  - `it('drops the mark when a member edits the value')`.
  - `it('marks an enriched name on the record page')`.
  - `it('shows the header icon for an attribute with a source')`.
  - `it('adds no query to the people table')`: equal query counts with and without marked values.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement** with the Lucide `sparkles` icon.
- [ ] **Step 4: Run** the file. Expected: PASS.
- [ ] **Step 5: Walk** a record page and a table in Chromium and WebKit, light and dark. If the cell tint reads as noise, use an icon in the cell instead.
- [ ] **Step 6: Commit** `feat(enrichment): mark every enriched value`.

### Task 11b: Default enriched attributes (stage 6)

**Files:**
- Create: a migration adding nullable jsonb `workspaces.enrichment_settings`, `app/Data/EnrichmentSettings.php` (shaped like `AiSettings`), `packages/Enrichment/src/Actions/AddDefaultEnrichedAttributes.php`
- Modify: `app/Models/Workspace.php` (the `:default` cast), `src/Enums/EnrichmentField.php` (a `Location` case and `defaults(EnrichmentKind)`), `src/Actions/AddEnrichedAttribute.php` (shared with the defaults), the run entry in `src/Actions/RunEnrichments.php`, `src/Filament/Pages/EnrichmentPage.php` (copy), the five lang files
- Test: new `tests/Feature/Enrichment/DefaultAttributesTest.php`

**Interfaces:**
- Produces: `EnrichmentSettings` with `addedFields = []`, a list of `kind:field` strings. `EnrichmentField::defaults(EnrichmentKind $kind): list<self>`: companies get description, industry, location, employee range and founded year; people get location. `Location` is text, stored as city, region and country joined with ", ", blanks skipped.

- [ ] **Step 1: Write the failing tests:**
  - `it('adds the default attributes on the first run, mapped and owned by the workspace')`.
  - `it('adds them even when a member without FieldsManage runs the lookup')`.
  - `it('never adds a default again after a member deletes it or switches its source off')`.
  - `it('skips a field that already has a mapped attribute')`.
  - `it('adds nothing while the allowance is 0')`.
  - `it('fills the defaults from a profile stored before they existed without a call')`: `Http::assertNothingSent()`.
  - `it('joins city, region and country into the location')`: dataset with a blank region.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement.** The run adds the defaults before it dispatches, under a lock on the workspace row, acting as the workspace owner.
- [ ] **Step 4: Run** the file and the Task 10 mapping tests. Expected: PASS.
- [ ] **Step 5: Walk** the companies table after a faked run in Chromium and WebKit, light and dark.
- [ ] **Step 6: Rehearse the migration** on anonymized production data.
- [ ] **Step 7: Commit** `feat(enrichment): add default enriched attributes on the first run`.

### Task 12: AI autofill (stage 7)

**Files:**
- Modify: `app/Contracts/Entitlements.php:27`, `app/Services/SelfHostedEntitlements.php:48`, `packages/Cloud/src/Entitlements/PlanEntitlements.php:118`, `packages/Cloud/tests/Feature/CloudProviderTest.php:148`
- Create: `app/Contracts/AiCredits.php`, `app/Services/FreeAiCredits.php`, `packages/Chat/src/Services/MeteredAiCredits.php`. Bind in `AppServiceProvider:230` and in `packages/Chat/src/ChatServiceProvider.php`
- Modify: `packages/Chat/src/Enums/AiCreditType.php` (`Autofill = 'autofill'`), its label on the usage page, the SystemAdmin sweep
- Create: `packages/Enrichment/src/Agents/AutofillAgent.php`, `src/Kinds/AttributesAutofill.php`, `src/Queries/RecordFactsQuery.php`
- Modify: `src/Enums/EnrichmentKind.php` (`AttributesAutofill = 'attributes.autofill'`), `config/enrichment.php` (`autofill.provider`, default `anthropic`), `src/Filament/AutofillFormSection.php`, `src/Filament/EnrichAction.php` (record, selection and column runs)
- Test: new `tests/Feature/Enrichment/AttributeAutofillTest.php`

**Interfaces:**
- Produces:

```php
// Entitlements. HQ only on relaticle.com, true on a self-hosted install.
public function allowsAutofill(Workspace $workspace): bool;

interface AiCredits
{
    public function affordable(Workspace $workspace): bool;
    public function quote(string $model, bool $web): int;   // CreditService::calculateCredits()
    public function charge(Workspace $workspace, User $user, string $model, int $inputTokens, int $outputTokens, int $webCalls, string $key): void;
}

/** @return array<string, string> label => value. Built-in fields and plain attribute values only. */
RecordFactsQuery::for(Model $record): array;
```

The agent uses `#[UseCheapestModel]` and structured output shaped by the attribute's type, as `NextStepSuggester` does. Its answer is a value, a confidence and its sources. With the web toggle it gets search and fetch, at most 3 of each. It gets no other tool. A text answer is cut off at 2,000 characters (my call). The value is stamped `WriteSource::Ai` with the confidence. The kind's row targets the attribute, and its `preview()` returns credits and no recipients.

Autofill works on text, textarea, number, currency, select, multi-select, tags, toggle, date and link attributes. The form offers three prompt templates as lang keys: summarize this record, describe this company, recent news.

- [x] **Step 1: Ask the founder** for one live call on the cheapest Anthropic model with structured output and web search in one request. If it fails, the agent makes two calls: research, then shape.
  - Result, 2026-12-18: one request works. laravel/ai sent `output_config` json_schema with `web_search_20250305` and `web_fetch_20250910` (`max_uses` 3) and `tool_choice: auto`. The cheapest configured model, `claude-haiku-4-5-20251001`, answered the schema in 11 s with three source URLs. It read 11,485 input and wrote 199 output tokens, so the web quote must cover search results in the input.
- [ ] **Step 2: Write the failing tests,** with the agent faked:
  - `it('answers a select attribute with one of its options or blank')`: an unknown option saves blank, and no option is created.
  - `it('charges one credit for a plain fill and nothing for a blank one')`: one ledger row of type `autofill`.
  - `it('charges the web price when it searched')`: the amount equals `quote($model, true)`.
  - `it('refuses before the run on an empty balance')`: the agent is never prompted.
  - `it('fills only an empty value')` and `it('replaces only its own value on Run again')`: a typed value and a value Rela wrote both stay.
  - `it('never offers email or phone attributes')`.
  - `it('keeps notes, emails, encrypted attributes and the stored profile out of the prompt')`.
  - `it('runs without web tools when the workspace switched web search off')`.
  - `it('stores blank for an answer the attribute cannot hold')`: a date attribute given prose, and a text answer of 2,001 characters.
  - `it('states the credits before a column run')`: the confirmation shows the quote times the record count.
  - `it('hides With AI and the run actions without the entitlement')`, and REST and MCP answer 422 for `attributes.autofill`.
  - `it('removes the rows of a deleted attribute')`.
  - `it('shows the confidence and the sources on the record')`.
  - In `CloudProviderTest.php`: HQ is allowed, another workspace is not, and a self-hosted install is.
- [ ] **Step 3: Run** both files. Expected: FAIL.
- [ ] **Step 4: Implement.** `charge()` passes the row's id and attempt as the idempotency key.
- [ ] **Step 5: Run** both files and `composer test:arch`. Expected: PASS, and Enrichment uses nothing from Chat.
- [ ] **Step 6: Commit** in two: `feat(chat): charge ai credits through a core contract`, `feat(enrichment): fill an attribute with ai`.

### Parity revision, 2026-12-18

Tasks 13 to 20 replace the old Tasks 13 to 16. The spec's decisions 19 to 24 drive them. Read the spec's sections "Enrichment has no surface of its own", "Enriched attributes are a fixed, locked set", "AI autofill has four types, and a member runs it", "Enrichment always runs, and a refresh updates only what nobody edited" and "Every value shows its source in its edit history" before any of them. Each task deletes the code it makes dead, including its tests, lang keys in five locales and `phpstan-method-length.php` entries.

### Task 13: No surface (stage 8)

**Files:**
- Delete: `packages/Enrichment/src/Filament/Pages/EnrichmentPage.php`, `resources/views/filament/pages/enrichment.blade.php`, `src/Filament/EnrichAction.php`, `src/Filament/ReviewNotice.php`, `resources/views/{profile,waiting}.blade.php`, `src/Actions/{ApplyEnrichments,DismissEnrichments,RemoveEnrichedData}.php`, `src/Kinds/PeopleLinkedInSearch.php`, `src/Http/Controllers/EnrichmentController.php`, `routes/api.php`, `app/Mcp/Tools/Enrichment/*`
- Modify: `app/Mcp/Servers/RelaticleServer.php`, the MCP guide's tool count, `app/Models/User.php` (the `enrichment:use` ability), `packages/Documentation/src/Facts/CoreFacts.php`, `app/Filament/Resources/{PeopleResource,CompanyResource}.php` and their `View*`/`List*` pages, `src/Enums/{EnrichmentStatus,EnrichmentOperation,TregEndpoint}.php` (no `pending`, `review`, `dismissed`, `apply`, `dismiss`, Serper), `src/Models/Enrichment.php` (no candidates), `src/Kinds/PeopleLinkedIn.php` (a field that fails its rule is not written, and a company is never created), `src/ProtectEnrichedEdits.php`, `src/EnrichmentServiceProvider.php`
- Test: rewrite `tests/Feature/Enrichment/*` that drove the removed surfaces through the internal actions and commands; delete the REST and MCP enrichment tests

**Interfaces:**
- Keeps: `RequestEnrichments`, `RunEnrichments`, `HandleEnrichment` for internal callers, `EnrichmentsQuery`, the jobs, `enrichment:run` and `enrichment:prune`.

- [ ] **Step 1: Write the failing tests:**
  - `it('offers no enrichment page, action, route or tool')`: the page URL 404s, a person and a company page carry no Enrich or remove action, `/api/v1/enrichments` 404s, and the MCP server lists no enrichment tool.
  - `it('writes nothing for a field that fails its rule, and keeps no candidate')`: an employer conflict leaves job title and company empty, the row reads `applied`.
  - `it('never links a person to a company it would create')`.
  - `it('never searches by name')`: a person with a full name and a company but no address gets no row.
- [ ] **Step 2: Run** them. Expected: FAIL.
- [ ] **Step 3: Implement.** A migration drops the candidate column and rewrites `pending`, `review` and `dismissed` rows to `expired`.
- [ ] **Step 4: Run** `tests/Feature/Enrichment`, `tests/Feature/Mcp`, the MCP guide check in `tests/Arch/ConventionsTest.php` and `ApiDocumentationGenerationTest`, also with `RELATICLE_CLOUD=false`. Expected: PASS.
- [ ] **Step 5: Walk** a person and a company page in Chromium and WebKit: no Enrich control remains.
- [ ] **Step 6: Commit** `refactor(enrichment): remove the page, the review and the transports`.

### Task 14: The enriched set (stage 9)

**Files:**
- Create: `packages/Enrichment/src/Enums/EnrichedAttribute.php` (the set: record, code, field, type), a migration that creates the set in HQ and converts the attributes Task 11b added there, `src/Actions/CreateEnrichedAttributes.php`
- Modify: `packages/CustomAttributes/src/Filament/Management/Pages/CustomAttributesManagementPage.php` and its view (an "Enriched" badge beside "System", read through a CustomAttributes hook so the package names nothing), `packages/Cloud/src/Entitlements/PlanEntitlements.php` and `app/Services/SelfHostedEntitlements.php` (granting an allowance creates the set), `src/Actions/FillMappedAttributes.php` (reads the enum), `src/Filament/AutofillFormSection.php` (no "From enrichment"), `app/Data/EnrichmentSettings.php` (no `addedFields`)
- Delete: `src/Actions/{AddDefaultEnrichedAttributes,AddEnrichedAttribute}.php`, `AutofillMode::Enrichment`
- Test: new `tests/Feature/Enrichment/EnrichedAttributesTest.php`, replacing `DefaultAttributesTest.php` and the mapping tests

- [ ] **Step 1: Write the failing tests:**
  - `it('creates the enriched set only in a workspace with an allowance')`.
  - `it('refuses to delete, rename or switch off an enriched attribute')`: through the settings page, REST and MCP.
  - `it('shows the Enriched badge beside System')`.
  - `it('fills the set from a profile stored before it existed without a call')`: `Http::assertNothingSent()`.
  - `it('fills only empty values and stamps them enrichment')`.
  - `it('offers no From enrichment choice')`.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement.** The set uses `system_defined`, so the deletion gate already refuses it.
- [ ] **Step 4: Run** the file and `tests/Feature/CustomAttributes`. Expected: PASS.
- [ ] **Step 5: Walk** the attributes settings page in Chromium and WebKit, light and dark. Inspect the badge.
- [ ] **Step 6: Rehearse the migration** on anonymized production data.
- [ ] **Step 7: Commit** `feat(enrichment): keep enriched attributes as a fixed set`.

### Task 15: Always on (stage 10)

**Files:**
- Create: `packages/Enrichment/src/Console/Commands/SweepEnrichmentsCommand.php`, a migration that queues it (delayed, `afterCommit`, on `imports`, as `core.md` requires)
- Modify: `src/EnrichmentServiceProvider.php` (created listeners for `People` and `Company`), `src/Actions/RequestEnrichments.php` (acts as the workspace owner), `src/Console/Commands/RunQueuedEnrichmentsCommand.php` (a row the allowance cannot cover waits for the month)
- Test: new `tests/Feature/Enrichment/AutomaticEnrichmentTest.php`

**Carried over from the Task 4 review:**
- `Kind::inputs(automatic: true)` has no test. With the name search gone, `automatic` may be dead: delete it if nothing reads it.

**Carried over from the Task 13 review:**
- `PeopleLinkedIn::find()` stops at the first address that hits, even when the profile fails name evidence, so a better second address is never tried. One person gets one paid chain, so order the addresses instead: an address whose local part holds the surname, then one on the linked company's domain, then the rest. Rewrite `it('counts no match for a profile it cannot confirm and looks the person up again once an address is added')` so the fake answers the wrong profile for `sam@example.test` on both runs and the second run asks `sam.thomas@birch.test` first.
- The record-deleted-during-save branch in `LookUpEnrichment` (`failed`, `record_missing`, match released) has no test. Add one.

- [ ] **Step 1: Write the failing tests:**
  - `it('looks up a new person with an address and a new company with a domain')`: dataset of `WEB`, `MAILBOX`, `IMPORT`, `API`, `MCP`, `CHAT`.
  - `it('skips sample records')`.
  - `it('sends nothing from a workspace with no allowance')`.
  - `it('acts as the workspace owner')`.
  - `it('sweeps existing records once, newest first, inside the allowance')`: a second sweep queues nothing.
  - `it('holds a row the allowance cannot cover until the month turns')`: `travelTo` the first of next month and the hourly command dispatches it.
  - `it('looks up after the record commits')`.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the file and `tests/Feature/EmailIntegration` with the email flag off (`CompanyDomainMatcher`). Expected: PASS.
- [ ] **Step 5: Commit** `feat(enrichment): enrich new and existing records on their own`.

### Task 16: Edit history (stage 11)

**Files:**
- Modify: `app/Enums/CreationSource.php` (`ENRICHMENT`, `AI`), `src/Jobs/{LookUpEnrichment,FillWithAi,FillMappedAttribute}.php` (bind them with `CurrentSource::during`), the activity renderer that names actors, the SystemAdmin sweep, `packages/CustomAttributes/src/Filament/Integration/Factories/{FieldColumnFactory,FieldInfolistsFactory}.php` and `Support/SourceMark.php` (no cell label; bolt header for enriched, AI badge plus sparkle for autofill)
- Create: a right-click menu (Copy, Paste, View edit history, Clear value) for table cells and record values, and an edit history popover read from the activity log. CustomAttributes owns both and reads history through a hook the app registers
- Test: new `tests/Feature/CustomAttributes/EditHistoryTest.php`, `tests/Browser/CRM/EditHistoryTest.php` tagged `webkit`

- [ ] **Step 1: Write the failing tests:**
  - `it('lists a value's changes newest first with who and when')`.
  - `it('names Enrichment and AI autofill as the actor')`, also in the record's activity feed.
  - `it('clears a value from the menu and logs it')`.
  - `it('shows the bolt and its tooltip on an enriched column and the AI badge on an autofill column')`.
  - `it('adds no query to the people table')`.
  - Browser: right-click a cell opens the menu, View edit history opens the popover, Escape closes both. A long press opens it at 390 px.
- [ ] **Step 2: Run** them. Expected: FAIL.
- [ ] **Step 3: Implement.** Try the column factory first. Name a custom column in the PR body only if the factory cannot carry it.
- [ ] **Step 4: Run** them, the browser file with `--browser safari` too, and `composer test:arch`. Expected: PASS.
- [ ] **Step 5: Walk** a table and a record page in Chromium and WebKit, light, dark and 390 px. Inspect each screenshot.
- [ ] **Step 6: Commit** `feat(custom-attributes): show a value's edit history`.

### Task 17: Autofill types (stage 12)

**Files:**
- Modify: `src/Data/AutofillSetting.php` (type, prompt, variables, confidence, new options), `src/Filament/AutofillFormSection.php` (the switch and the type select, "Use variable"), `src/Agents/AutofillAgent.php` and `src/Kinds/AttributesAutofill.php` (four types, attribute types per type, prompt completion reads only its variables, classify may create an option), `src/Filament/AutofillActions.php` (column header items, hover run button, "Recalculate with AI", the "Recalculate values" confirmation, the toast, "AI is thinking..."), `src/Actions/RunAutofill.php` and the `AiCredits` callers (10 or 1 credits, blank text refunded, unmatched classification charged), `resources/views/autofill.blade.php` (the confidence dot and its hover card)
- Test: `tests/Feature/Enrichment/AttributeAutofillTest.php`

**Carried over from the Task 16 review:**
- Copy writes the paste format to the clipboard, so another app gets `["nora@birch.test"]`, `1`/`0` or UTC ISO. Copy one item per line, a bare value for one item, and the shown text for toggles and dates. Paste splits on newlines when there are any, else on commas, and maps Yes and No for toggles.
- Tab leaves the value menu while it stays open. Close it on focus out.

- [ ] **Step 1: Write the failing tests:**
  - `it('offers each type only on its attribute types')`: dataset of the spec's table.
  - `tests/Feature/Chat/UpdateCustomAttributeToolTest.php` "says a field takes no settings when a retired one is asked of a field type with none left" fails since Task 12, because a date field now lists the autofill settings. The spec offers no type on dates, so this task makes it pass unchanged.
  - `it('hides Web agent while the workspace web search switch is off')`.
  - `it('lets prompt completion read only its variables')`.
  - `it('creates an option only when new options are allowed')`.
  - `it('charges 10 credits for web agent and 1 otherwise')`, `it('refunds a blank text answer')`, `it('charges an unmatched classification')`.
  - `it('states the records and credits before a column run')`: "15 records will be updated. 150 credits will be used".
  - `it('shows the confidence dot only when confidence levels are on')`.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement.** Existing autofill settings convert by code: a prompt with web becomes Web agent, a select becomes Classify record, any other becomes Prompt completion with every attribute.
- [ ] **Step 4: Run** the file and `packages/Cloud/tests/Feature/CloudProviderTest.php`. Expected: PASS.
- [ ] **Step 5: Walk** the form and a column run in Chromium and WebKit, light and dark. Inspect each screenshot.
- [ ] **Step 6: Commit** `feat(enrichment): fill attributes with four ai autofill types`.

### Task 18: Refresh (stage 13)

**Files:**
- Create: `packages/Enrichment/src/Console/Commands/RefreshEnrichmentsCommand.php`
- Modify: `bootstrap/app.php` is not touched: `EnrichmentServiceProvider` schedules the daily `enrichment:refresh`. `src/Jobs/LookUpEnrichment.php`
- Test: `tests/Feature/Enrichment/AutomaticEnrichmentTest.php`

**Carried over from the Task 16 review:**
- `OpenValueQuery` reads a member's clear from the activity log, which `activitylog:clean` prunes after 365 days, so a clear stops counting after a year. The log is also keyed by attribute code, which a deleted and recreated attribute, or a people attribute coded `company`, shares. Read the clear from the value row instead. `custom_attribute_values` has `source` and `updated_at` but no `created_at`, and a form save at create time also writes a blank `user` row, so the row needs a stamp a member clear sets and a create-time blank write does not (for example `cleared_at`). A migration backfills it from the existing change log once. The company link keeps its own rule. Test: clear, travel 366 days, run `activitylog:clean --force`, then the refresh and an autofill run leave it empty.
- `AutofillQuery::emptyRecordIds` counts cleared records that the run then skips, so the confirmation's count is wrong. Read the same owner.

- [ ] **Step 1: Write the failing tests:**
  - `it('refreshes a matched record with one profile call and one match')`: `travelTo` 6 months and a day past `looked_up_at`.
  - `it('updates a value nobody edited')`: job title and an enriched attribute, restamped, and the written list gains the entry.
  - `it('leaves an edited or a cleared value alone and suggests nothing')`: dataset of two.
  - `it('never creates a company')` and `it('sends nothing for a record refreshed less than 6 months ago')`.
- [ ] **Step 2: Run** the file. Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the file. Expected: PASS.
- [ ] **Step 5: Commit** `feat(enrichment): refresh enriched records every six months`.

### Task 19: Published text (stage 14)

**Files:**
- Modify: `packages/Cloud/resources/markdown/policy.md` (sections 3, 5 and 10), `packages/Cloud/resources/views/marketing/security.blade.php`, the bolt tooltip's lang key
- Test: `packages/Cloud/tests/Feature/Marketing/SecurityPageTest.php`, `PublicPagesTest.php`

- [ ] **Step 1: Draft** the three policy sections and the GetLeads and Crawl4AI security rows. Show the founder the draft and wait for his yes.
- [ ] **Step 2: Add** the provider names to `SecurityPageTest`. Run it. Expected: FAIL.
- [ ] **Step 3: Apply** the approved text.
- [ ] **Step 4: Run** `SecurityPageTest`, `PublicPagesTest` and `composer test:arch`. Expected: PASS.
- [ ] **Step 5: Commit** `docs(enrichment): name the providers and the retention period`.

### Task 20: Finish

- [ ] **Step 1: Update the guidelines.** Edit the Enrichment row and rules in `.ai/guidelines/relaticle/architecture.md`: no surface of its own, the fixed enriched set, automatic runs. Run `php artisan boost:update`, keep only that hunk, and copy `AGENTS.md` to `GEMINI.md`.
- [ ] **Step 2: Run the gates** from Global Constraints. Fix what they report.
- [ ] **Step 3: Rehearse the migrations again** on anonymized production data, all of them in order.
- [ ] **Step 4: Check the self-hosted build.** With `RELATICLE_CLOUD=false`, run Arch, Smoke and `ApiDocumentationGenerationTest`, once with a provider token and once without.
- [ ] **Step 5: Check the zero-allowance workspace** in a browser: no enriched set, no bolt, no Web agent type, and nothing queued on create.
- [ ] **Step 6: Write the pull request body** to the PR rules: lead, what changed, why this way, behavior to know, tests, checked, not checked. It names the dropped table and columns, the removed REST endpoints and MCP tools, the one-time sweep and the two live calls.
- [ ] **Step 7: Show the founder** the body and the branch. Push and open the pull request only on his yes, then watch the `Tests` workflow by polling check-runs.
