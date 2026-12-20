# Enrichment: automatic lookups, enriched attributes and AI autofill

**Date:** 2026-12-17
**Status:** Approved 2026-12-17, revised 2026-12-18 for full parity with the reference CRM. Stages 1 to 7 are built

## Summary

Enrichment grows from one LinkedIn link for one person into the way a workspace fills records nobody typed. It runs on its own: every person with an email address and every company with a domain is looked up when it is created, and existing records are looked up once. What it finds lands in a fixed set of enriched attributes. A member can fill any other attribute with AI. Every value shows where it came from in its edit history, and a value a member typed or cleared is never overwritten. It ships as one pull request in ordered stages, on a new branch cut from `main`.

The need shows in HQ's own data (production, 2026-12-17). Mailbox sync created 199 of 310 people and 182 of 217 companies, so most are named by an address or a domain label. 40 people and 12 companies have a LinkedIn link. The pilot fills one link for one person at a time, behind a ten-minute review held in Redis.

Two pull requests are already merged: #1393 moved the pilot into `packages/Enrichment`, and #1399 gave people a private avatar. The 18 decisions below were taken one at a time on 2026-12-16 and 2026-12-17. On 2026-12-18 you asked for full parity with the reference CRM. Its app was checked live that day, screen by screen, and decisions 19 to 24 replaced the parts that differed. A choice I made alone says "my call".

## What it must do, what it leaves out, and what would make it a failure

It must do five things:

- Fill a person's LinkedIn link, photo, job title, name, company and enriched attributes from an email address or an existing link, with no click.
- Fill a company's LinkedIn link, name, logo and enriched attributes from a domain, with no click.
- Let a member fill an attribute with AI, using one of four autofill types.
- Show the source of every value in its edit history, and never overwrite a value a member typed or cleared.
- Leave a workspace with no allowance exactly as it is.

It leaves out: a page, a button, a counter or a review list for enrichment; a per-record removal action; enrichment through REST, MCP or Rela; mapping a stored field into a custom attribute; a lookup by name alone; manual photo upload; selling more lookups; AI runs that start on their own; and a rule or workflow engine.

It has failed, even if every test passes, when any of these happens:

- A typed value is overwritten, or a value a member cleared comes back.
- One retry pays a provider twice.
- A record goes to a provider from a workspace with no allowance, or to a provider the security page does not name.
- A raw provider payload, a found email address or a found phone number is stored.
- Enriched attributes appear in a workspace with no allowance.
- `Relaticle\CustomAttributes` names Enrichment, or `Relaticle\Enrichment` uses Chat.

## Constraints

- `tests/Arch/ArchTest.php` fails Enrichment when it uses Chat or Cloud, and fails CustomAttributes when it uses `App`. `app/` may use Enrichment: `app/Mcp/Tools/Enrichment` and `ViewPeople` already do.
- Actions are `final readonly` with one `execute()`, verb first, no `Action` suffix. A reusable read is a query class. A method stays within 60 lines. Network calls go through `Http`.
- Migrations have `up()` only and are rehearsed on anonymized production data. A self-hosted upgrade runs migrations and nothing else.
- The self-hosted build has no Cloud. There, enrichment runs on the operator's own Treg token and AI autofill runs free on the install's own model keys.
- Only HQ has an allowance today: `enrichmentAllowance()` answers 500 for HQ and 0 for every other workspace.
- Published text changes in the pull request that changes behavior.

## Approaches

Three shapes were weighed for the whole feature.

| | Shape | What it trades |
|---|---|---|
| A | One engine. A row per record, kind and target. Each kind owns its eligibility, lookup, targets and save rules. An attribute names its own source | One state machine, one marker and one removal for people, companies and AI. The first stage is larger, because the pilot's Redis review is replaced before any new field lands |
| B | A feature per case. The pilot stays for people, companies get a second set of classes, AI autofill lives in Chat | Fastest first result. Three state machines, three places that decide whether a value may be written, and no shared removal |
| C | Fixed enriched attributes on every workspace | No mapping screen to build. 23 attributes appear in every workspace, including the ones that never enrich, and a workspace cannot choose where a field lands |

You picked A on 2026-12-17, with every item in one pull request. I argued for a split by size and you kept one. The parity revision of 2026-12-18 keeps A's engine and takes C's fixed attributes, created only in a workspace with an allowance, so the cost C carried is gone. The stages below are the commit order, and each one leaves the suite green.

## Decisions

| # | Question | Choice |
|---|---|---|
| 1 | People providers | GetLeads by email, then Descovo Lite, then Descovo Standard. One HarvestAPI profile call for the photo and employer. No name search (decision 19) |
| 2 | Provider layer | `TregClient` stays the one transport. An enum owns each endpoint's ID, method, cost ceiling and recipient label |
| 3 | State | One `enrichments` table replaces the Redis `LinkedInReview` |
| 4 | Contract | The internal `request` and `run` take lists of up to 50. No transport exposes them (decision 19) |
| 5 | Execution | One queued job per row, no `Bus::batch`. `imports` lane, one try, 180 s timeout, 150 s HTTP deadline |
| | The shared shape | A row per record, kind and target attribute. Candidates are target and value pairs. The kind owns eligibility, lookup and targets |
| 6 | Who is eligible | An individual address or an existing link. Every individual address is tried in order. Role addresses are refused. A name alone is never looked up |
| 7 | What saves itself | Decided per field. Link, photo and name save on name evidence. Job title and company also need the employer to agree. A field that fails its rule is not written, and nothing waits |
| 8 | Fields | Five written into built-in fields, plus the fixed enriched attributes (decision 20). No found emails or phones, no raw payload |
| 9 | Photo | A private stored copy in the `avatar` collection, cached for a day on a URL that changes with the file |
| 10 | Removal | No removal action. A member clears a value like any other. A field enrichment wrote is written again only by a refresh that finds it untouched |
| 11 | Limits | The monthly allowance counts matches and covers people and companies. The daily dollar cap is one counter for the install |
| 12 | Retention | The stored profile is cleared at 12 months. Rows stay while the record exists |
| 13 | Companies | GetLeads by domain, Crawl4AI on a miss, then one HarvestAPI company profile call |
| 14 | Mapping | None. The enriched attributes are a fixed set (decision 20) |
| 15 | Where AI autofill lives | In Enrichment. It charges AI credits through a core contract that Chat binds. Lookups keep the match allowance |
| 16 | What AI autofill is | Four autofill types (decision 23). The attribute's type shapes the answer |
| 17 | Triggers | Lookups always run on new records and once on existing ones. A refresh updates a value only while it still holds what enrichment wrote. AI runs stay manual |
| 18 | Marker | A lilac cell tint and a bolt icon on enriched column headers. An AI column shows an AI badge and a sparkle. No hover label on a cell and no mark on the record page |
| 19 | Surfaces | No Enrichment page, Enrich action, review list, removal action, REST or MCP operation, or Rela tool. Enrichment shows only in the values it writes |
| 20 | Enriched attributes | A fixed set of system attributes, locked against delete, rename and switch-off, with an "Enriched" badge. Created in a workspace on the day it gets an allowance |
| 21 | Edit history | Right-click a table cell or a record value: Copy, Paste, View edit history, Clear value. History names the member, "Enrichment" or "AI autofill", with no restore |
| 22 | Edited values | A value a member typed or cleared always wins. A refresh never suggests |
| 23 | AI autofill | A switch, then one of four types: Web agent, Prompt completion, Summarize record, Classify record. Prompt variables, confidence dots, 10 credits for a web run and 1 otherwise |
| 24 | Mailbox records | Enriched like any other record, because the reference CRM enriches synced contacts |

## One table carries every lookup and write

An `enrichments` row belongs to a workspace and points at one record. It is unique per record, kind and target attribute. It holds the status, the stored profile, the list of fields it wrote with the value before and after, the rule that saved it, the lookups made and their cost, and who asked. The profile and written values are encrypted.

There are three kinds. `people.linkedin` exists. `companies.profile` and `attributes.autofill` are new (names are my call). The two lookup kinds have no target attribute. An autofill row targets the attribute it fills, so a record has one row per AI attribute.

A row is `queued`, `running`, `applied`, `no_match`, `failed`, `restricted` or `expired`. Nothing waits for a member, so the `pending`, `review` and `dismissed` states and the stored candidates go. A run takes records with no row and retries `failed` and `expired` rows. It leaves the rest alone, so a second trigger never pays twice.

The row stores a fingerprint of the inputs it sent. A `no_match` row runs again once the inputs change, such as a new address. A `restricted` row never runs (my call).

`LinkedInReview` and the `linkedin_approvals` table are deleted. The approvals table had zero rows in production. `linkedin_usage` and `linkedin_suppressions` keep their names (my call): a rename needs the Horizon pause deploy step and changes nothing a member sees.

## Enrichment has no surface of its own

The reference CRM has no enrichment page, no Enrich action in record actions, the bulk toolbar or the command menu, and no enrichment endpoint. Its command menu answers "enrich" only with marketplace apps. Relaticle matches it:

- The Enrichment page, the record page's Enrich action and card, the review list and "Remove enriched data" are removed.
- The REST endpoints under `/v1/enrichments`, the `enrichment:use` token ability and the MCP enrichment tools are removed. Zero production tokens held `enrichment:use` on 2026-12-16. Enriched values reach REST, MCP and Rela through the ordinary record reads.
- Rela gets no enrichment tool. Its record tools read the enriched attributes like any other.
- No counter shows the matches left. The allowance still caps spending, and the system admin panel reads it.

`HandleEnrichment` keeps one loop for the automatic triggers and the refresh. `list` stays a query class for the tests and the system admin panel, because the arch test fails a `List*` class in an `Actions` folder.

## A run is one job per row, and nothing is paid twice

A run dispatches one job per row on the `imports` lane with one try and a 180 s timeout. The row's status is the only progress record. `TregClient` has an idempotency key per row and step, a branch for HTTP 429, and a cost ceiling for every endpoint in the enum. The production allow-list in `EnrichmentServiceProvider` is built from the enum, and a test reads it, because an endpoint missing there passes CI and fails live.

The endpoints are `getleadsio.people.enrich.from_email`, `descovo.people.identity.resolve`, `harvestapi.linkedin.user.profile.main`, `getleadsio.companies.enrich`, `crawl4ai.companies.enrich` and `harvestapi.linkedin.company.profile`. `serper.web.search` leaves the enum with the name search.

A row the daily cap cannot pay, or that met a 429, goes back to `queued`. An hourly `enrichment:run` dispatches queued rows. The daily cap is one counter for the install, because there is one provider wallet.

The allowance counts matches, so a miss costs nothing against it. A run reserves one match per row before it dispatches and returns the reservation on a miss. A row that cannot reserve stays `queued` until the month turns, and the hourly command picks it up then (my call). A batch never overshoots.

Every lookup acts as the workspace owner, because no member asks for it.

## A person is filled from an address, and each field decides for itself

A person is eligible with an individual address or an existing LinkedIn link. A link means one profile call and no search. Every individual address is tried in order. A role address such as `info@` is never sent to a provider, and a person with nothing else is skipped (36 in HQ). A name alone is never looked up.

A match writes up to five built-in fields, and fills the person's enriched attributes:

| Field | Written when |
|---|---|
| LinkedIn link | The attribute is empty |
| Photo | A photo came back. A copy is stored as the person's avatar |
| Job title | The attribute is empty and the employer agrees |
| Name | The current name contains `@` |
| Company | The person has none and the employer matches an existing company exactly. No company is created |

Name evidence means one of two things. The person's full name equals the profile's first and last name. Or the profile's last name, four letters or longer, appears before the `@` of the address. The link, photo and name save on name evidence. Job title and company save only when the employer agrees too. The employer agrees in three cases. Its domain is the address's domain or one of the company's domains, and a free-mail domain never counts. Its LinkedIn URL is the company's. Or the two names are equal ignoring case and punctuation. A field that fails its rule is not written, and nothing waits. The row records which rule saved each field.

An exact company match is the employer's LinkedIn URL on a company, then the employer's domain through `CompanyDomainMatcher`, which skips public mail domains. A name alone never links two records.

The row keeps the profile: headline, about, city, region, country, employer, employer URL, employer domain, job start date, seniority and connections. The enriched attributes read from it.

The photo is downloaded from `media.licdn.com` only, through `SsrfGuard`, with no redirects, a 1 MB cap, a 10 s limit, and JPEG, PNG or WebP only. A failed download never blocks the other fields. It is served by the signed-in route with `private, max-age=86400, immutable`.

## A company is filled from its domain

A company is eligible with a domain or an existing LinkedIn link, never a name alone. Free-mail and shared-host domains are refused. GetLeads is asked first by domain, then Crawl4AI on a miss, then HarvestAPI once for the profile of the page found. A finder's answer counts only when it echoes the domain that was asked.

Three built-in fields are written: the `linkedin` attribute when empty, the name while it still equals the domain label, and the LinkedIn logo when the favicon job found none. The company's enriched attributes are filled too. The row keeps description, industry, specialities, employee range, employee count, founded year, company type, city, region, country, followers and revenue range.

Employee counts arrive in several shapes ("1 to 10", "11-50 employees", 3). They are normalized into eight ranges: 1-10, 11-50, 51-200, 201-500, 501-1,000, 1,001-5,000, 5,001-10,000 and 10,001+ (my call).

On 11 HQ domains, run at no cost on 2026-12-17, GetLeads found 3 of the 9 it was asked. Crawl4AI was tried on 4 of the 6 misses and found 2. Providers outside this chain found 3 more. 7 of the 8 found companies came with a LinkedIn page.

## Enriched attributes are a fixed, locked set

The reference CRM ships enriched attributes as system attributes. Its attribute settings list each one with a grey "System" badge and a lilac "Enriched" badge, and an enriched attribute's menu offers only Copy ID and Copy slug. Relaticle matches it with the fields our providers return:

| Record | Enriched attributes | Type |
|---|---|---|
| Company | Description | Text |
| Company | Industry | Text |
| Company | Location | Text, city, region and country joined with ", " |
| Company | Employee range | Select, the eight ranges as options |
| Company | Founded year | Number |
| Company | Revenue range | Select |
| Person | Description | Text, from the profile's headline |
| Person | Location | Text |

The existing `linkedin` attributes and the person's `job_title` get the "Enriched" badge too, because enrichment writes them, and in a workspace with an allowance they are locked as system attributes like the set. The company's `domains` stays "System" only: a member types it, and lookups read it. The badge is a lilac pill the size of "System", placed right after it, and the row's menu sits apart from both. A locked enriched attribute's menu offers only Copy ID and Copy code, where the reference CRM says "Copy slug", because our API calls it the code. The list shows the built-in system attributes first, then the set in the order of the table above, then the members' own attributes.

- They are created as `system_defined` attributes the way `CreateWorkspaceCustomAttributes` creates today's system fields, so the deletion gate already refuses them. Rename and switch-off are refused the same way.
- They exist only in a workspace with an allowance above 0. A migration creates them for HQ. A workspace that gains an allowance gets them that day, from the code that grants it.
- An enum in Enrichment owns the set, the field each reads and its type. A value is written only into an empty value and stamped `WriteSource::Enrichment`. A profile stored before the attributes existed fills them with no paid call.
- "From enrichment" leaves the attribute form, the first-run defaults and `workspaces.enrichment_settings.added_fields` go, and the attributes Task 11b added in a workspace become the system ones by code.
- The attributes settings page shows the "Enriched" badge beside "System", in the lilac `enriched` token.

## AI autofill has four types, and a member runs it

An attribute's form gains the reference CRM's control: a switch, "Set up AI autofill", then an autofill type. The setting is read from `settings.additional['autofill']`, and CustomAttributes stores it and never interprets it. One registration hook in CustomAttributes adds the section, and Enrichment's provider registers it.

| Type | Attribute types | What it reads | Prompt |
|---|---|---|---|
| Web agent | Text, number, currency | Every attribute, plus the web | Required. "Describe what to research with AI" |
| Prompt completion | Text, number, currency | Only the attributes named as variables | Required. "Generate an LLM completion for a provided prompt" |
| Summarize record | Text | Every attribute | Optional. "Tell the AI what to generate from record details and attributes" |
| Classify record | Select, multi-select | Every attribute | Optional, same help |

- "Use variable" inserts `{{attribute}}` from a list of the record's attributes. Under the prompt the form says "AI will have access to all record attributes", or for Prompt completion "Use variables to specify which record attributes AI will have access to".
- Web agent has "Show confidence levels", checked by default. Classify record has "Allow AI to generate new options", off by default.
- It never reads notes, emails, encrypted attributes or the stored profile, and never fills email or phone attributes.
- Web agent makes at most 3 searches and 3 page reads. It needs an Anthropic or OpenAI model and the workspace's `ai_settings.webSearch` switch, so the type is hidden while that switch is off (my call).
- The value is stamped `WriteSource::Ai`. A run fills empty values and replaces values autofill wrote. It never replaces a value a member typed or Rela wrote.
- The agent runs on the cheapest model of one provider, set in `config/enrichment.php` and defaulting to Anthropic. Web text is untrusted: the agent has no tool beyond search and fetch, and the answer is validated against the attribute's type and a length cap.

A run is manual, because each one spends credits:

- The column header menu gains "AI autofill settings" and "Run AI autofill". Running asks "Recalculate values" with "By confirming the recalculation, 15 records will be updated. 150 credits will be used", then Cancel or Confirm.
- A hovered cell shows a "Run AI autofill" button, and the cell menu gains "Recalculate with AI". Several selected cells recalculate together.
- A started run shows the toast "AI recalculation requested" with "1 value is being recalculated", and the cell reads "AI is thinking..." until the value lands.
- With confidence levels on, a coloured dot sits beside the value: green for high, yellow for medium, red for low. Hovering it shows "Confidence level", the reasoning and the cited links.
- The column header shows an AI badge before the name and a sparkle after it, with the tooltip "AI autofill".

A run charges AI credits through the core contract that Chat binds to `CreditService` and core defaults to free. The price is flat: 10 credits a record for Web agent, 1 for the other three. A text answer that comes back blank is refunded. A classification that matches no option with new options off still costs its credit, as in the reference CRM. A spent balance refuses before the run. `AiCreditType::Autofill` keeps it apart from chat on the usage page.

AI autofill is on for HQ only at first. `Entitlements::allowsAutofill()` answers HQ only on relaticle.com and yes on a self-hosted install. Where it is off, the switch and the run actions are hidden.

## Enrichment always runs, and a refresh updates only what nobody edited

- Enrichment's provider listens for a created person or company and queues it after commit. Mailbox-synced records are enriched like any other: the reference CRM's sync help says "All synced contacts become records, enriched with useful data". Imported records are enriched too. Sample records are skipped, because their addresses are invented (my call).
- Existing records are looked up once, by a command the deploy queues: people and companies with an email or a domain and no row, newest first, inside the allowance.
- A daily `enrichment:refresh` makes one profile call per matched record every 6 months (my call). It counts as one match, replaces the stored profile, and fills enriched attributes that are still empty.
- A value is untouched when it still equals what the row's written list says enrichment last wrote, and still carries the `enrichment` source. A refresh overwrites an untouched value that changed, stamps it again and appends the new value to the written list.
- A value a member edited or cleared stays as it is, and nothing is suggested. A cleared value stays empty.
- A refresh never creates a company.

HQ created 534 people and companies in the 30 days to 2026-12-18, 449 of them by mailbox sync, against an allowance of 500 matches. A miss costs nothing, so the allowance covers most months, and the rest wait for the next one.

## Every value shows its source in its edit history

In tables, an enriched attribute's header shows a bolt icon with the tooltip "This is an enriched attribute. Relaticle fills it with data from GetLeads, Descovo, Crawl4AI and HarvestAPI." Its cells carry the lilac `enriched` tint. A cell has no hover label, and the record page shows no mark.

Right-clicking a table cell or a value on the record page opens Copy, Paste, View edit history and Clear value. The edit history popover lists each change newest first as "Member · 19 Dec 2026 1:22 AM" and "Updated: value". Enrichment's writes read "Enrichment" and autofill's read "AI autofill". There is no restore. The record's activity feed names the same actors, as in "AI autofill changed Pricing model to ...".

The history reads the activity log that `CustomAttributeChangeLog` already writes, with the old and new value and a source stamp, so it needs no new table. `CreationSource` gains `ENRICHMENT` and `AI` cases, and the lookup and autofill jobs bind them, so the log names them. The system admin sweep covers the two new cases.

A daily command clears a stored profile 12 months after its lookup. Rows are never pruned while the record exists, because the write-once rule reads their written list. A permanent delete removes the photo and the row. The timeline keeps old values for up to 365 days, which the policy already discloses.

## The published text changes in the same pull request

- Privacy policy: section 3 is rewritten, section 5 gains the retention period, and section 10 gains a use: looking up people and companies a workspace holds, automatically.
- Security page: GetLeads and Crawl4AI rows join Descovo and HarvestAPI. `SecurityPageTest` pins the provider names.

## Stages, in commit order

Stages 1 to 7 are built. Each stage leaves the suite green.

1. **One store.** The `enrichments` table and model, one daily counter, the endpoint enum, the idempotency key, the 429 branch, one job per row, the hourly `enrichment:run`, the match allowance.
2. **The full person.** The provider chain, eligibility, per-field saving, the photo and the stored profile.
3. **Removal and retention.** The daily clearing command.
4. **Companies.** The `companies.profile` kind, its endpoints and the range normalizer.
5. **Mapping.** `WriteSource::Enrichment` and late filling from the stored profile.
6. **The marker.** The tint and the semantic token.
7. **AI autofill.** `Entitlements::allowsAutofill()`, the credit contract, the agent and the `attributes.autofill` kind.
8. **No surface.** The page, the record action and card, the review states, removal, the REST and MCP operations and the name search are removed.
9. **The enriched set.** The fixed attributes, the badge, the lock, the HQ migration, and "From enrichment" removed.
10. **Always on.** The created listeners, the one-time sweep of existing records, the owner as actor.
11. **Edit history.** The two `CreationSource` cases, the right-click menu, the history popover, and the header icons and tooltips.
12. **Autofill types.** The four types, variables, confidence dots, flat pricing and the run surfaces.
13. **Refresh.** `enrichment:refresh`.
14. **Published text.** The policy and the security page.

## What is not verified yet, and the stage that checks it

- Nothing in the panels uses a right-click menu today. Stage 11 checks the menu in Chromium and WebKit and on a phone, where a long press must open it.
- Whether a Filament table can carry the menu, the hover run button and "AI is thinking..." without a custom column. Stage 11 tries the column factory first.
- A first mailbox sync creates hundreds of people in a day and can spend the month's allowance at once. The allowance is the brake, and the rest wait for the next month.
- `CompanyDomainMatcher` sits in the email integration package, which has its own feature flag. Stage 10 checks it with that flag off.

## It is done when these hold

- Feature tests cover each rule in both directions: a new person with an address is looked up and one from the sample source is not; a name match saves and a conflict writes nothing; each field is written only when empty and a typed or cleared value survives a refresh; a second trigger spends nothing; the run stops at the daily cap and the allowance, and resumes; the enriched set exists only with an allowance and cannot be deleted, renamed or switched off; each autofill type charges its flat price and refuses on an empty balance; the edit history names "Enrichment" and "AI autofill".
- A workspace with an allowance of 0 sees no enriched attribute, badge, bolt or autofill switch, and sends nothing to a provider.
- No route, MCP tool or Rela tool for enrichment remains, and the REST docs list none.
- The self-hosted build passes with Cloud deleted, with and without a provider token.
- Each migration is rehearsed on anonymized production data, and a second `migrate` is a no-op.
- The table, the record page, the edit history, the attribute settings and the autofill form are walked in Chromium and WebKit, in light, dark and at a phone width.

## Left to the builder

Column names and indexes, class names, the Filament components, the seeded option colors for employee range and revenue range, and the history popover's layout beyond what is named above.

## Your steps, none of them code

- Email GetLeads about product use, and ask whether enriched values may be exported.
- Get Descovo's written permission before any customer workspace gets an allowance.
- Send the notice that policy section 11 promises, and decide whether Google must be told about the section 10 change.
- Raise the Treg daily cap for the one-time sweep. At $1 a day, HQ's existing people and companies take about 12 days. The ceiling is about $12.
