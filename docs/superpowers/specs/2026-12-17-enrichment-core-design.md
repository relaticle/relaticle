# Enrichment: lookups, mapped attributes and AI autofill

**Date:** 2026-12-17
**Status:** Approved 2026-12-17. Nothing is built

## Summary

Enrichment grows from one LinkedIn link for one person into the way a workspace fills records nobody typed. A person is filled from an email address and a company from a domain. Any stored field can feed a custom attribute, an attribute can be filled by AI, and every value enrichment wrote is marked and removable. It ships as one pull request in ten ordered stages, on a new branch cut from `main`.

The need shows in HQ's own data (production, 2026-12-17). Mailbox sync created 199 of 310 people and 182 of 217 companies, so most are named by an address or a domain label. 40 people and 12 companies have a LinkedIn link. The pilot fills one link for one person at a time, behind a ten-minute review held in Redis.

Two pull requests are already merged: #1393 moved the pilot into `packages/Enrichment`, and #1399 gave people a private avatar. The 18 decisions below were taken one at a time on 2026-12-16 and 2026-12-17. A choice I made alone says "my call".

## What it must do, what it leaves out, and what would make it a failure

It must do five things:

- Fill a person's LinkedIn link, photo, job title, name and company from an email address or an existing link.
- Fill a company's LinkedIn link, name and logo from a domain, and keep its profile for mapping.
- Let a workspace send any stored field into a custom attribute, and let an attribute be filled by AI from a prompt.
- Mark every enriched value, undo it on request, and never overwrite a value a member typed.
- Offer the same operations from the panel, the REST API, MCP and Rela.

It leaves out: manual photo upload, an "Enriched" filter and a source column in exports, selling more lookups, AI answers that create new select options, AI runs that start on their own, and a rule or workflow engine.

It has failed, even if every test passes, when any of these happens:

- A typed value is overwritten, or a value a member removed comes back.
- One click or one retry pays a provider twice.
- A record goes to a provider in a workspace that never switched enrichment on, or to a provider the security page does not name.
- A raw provider payload, a found email address or a found phone number is stored.
- Attributes appear in a workspace that did not ask for them.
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

You picked A on 2026-12-17, with every item in one pull request. I argued for a split by size and you kept one. The ten stages below are the commit order, and each one leaves the suite green.

## Decisions

| # | Question | Choice |
|---|---|---|
| 1 | People providers | GetLeads by email, then Descovo Lite, then Descovo Standard. A Serper `site:linkedin.com/in` search for a full name when those miss or no address can be sent. One HarvestAPI profile call for the photo and employer |
| 2 | Provider layer | `TregClient` stays the one transport. An enum owns each endpoint's ID, method, cost ceiling and recipient label |
| 3 | State | One `enrichments` table replaces the Redis `LinkedInReview`. A waiting review belongs to the workspace |
| 4 | Contract | `request`, `run`, `apply` and `dismiss` take lists of up to 50. `get` reads one row, and `list` is added. Each item carries its own result or `error` code |
| 5 | Execution | One queued job per row, no `Bus::batch`. `imports` lane, one try, 180 s timeout, 150 s HTTP deadline |
| | The shared shape | A row per record, kind and target attribute. Candidates are target and value pairs. The kind owns eligibility, lookup and targets |
| 6 | Who is eligible | An individual address or an existing link. Every individual address is tried in order. A full name plus a company gets the name search. Role addresses are refused |
| 7 | What saves itself | Decided per field. Link, photo and name save on name evidence. Job title and company also need the employer to agree. A name-search match always waits |
| 8 | Fields | Five written with no setup. A default set of mapped attributes is added on a workspace's first lookup. The rest are stored encrypted for mapping. No found emails or phones, no raw payload |
| 9 | Photo | A private stored copy in the `avatar` collection, cached for a day on a URL that changes with the file |
| 10 | Removal | One "Remove enriched data" action. A field enrichment wrote once is never written again unless a member asks or a refresh finds it untouched |
| 11 | Limits | The monthly allowance counts matches and covers people and companies. The daily dollar cap is one counter for the install |
| 12 | Retention | The stored profile is cleared at 12 months and unreviewed candidates at 30 days. Rows stay while the record exists |
| 13 | Companies | GetLeads by domain, Crawl4AI on a miss, then one HarvestAPI company profile call |
| 14 | Mapping | The attribute names its source. A preset creates a matching attribute in one click |
| 15 | Where AI autofill lives | In Enrichment. It charges AI credits through a core contract that Chat binds. Lookups keep the match allowance |
| 16 | What AI autofill is | One prompt and a web toggle. The attribute's type shapes the answer |
| 17 | Triggers | Lookups on create and a scheduled refresh, both off by default. A refresh updates a value enrichment wrote that nobody edited since. A changed value a member edited becomes a suggestion. AI runs stay manual |
| 18 | Marker | A tinted cell and a neutral header icon with a tooltip in tables. Nothing on the record page |

## One table carries every lookup, review and write

An `enrichments` row belongs to a workspace and points at one record. It is unique per record, kind and target attribute. It holds the status, the candidates, the stored profile, the list of fields it wrote with the value before and after, the rule that saved it, the lookups made and their cost, and who asked. Candidates, profile and written values are encrypted.

There are three kinds. `people.linkedin` exists. `companies.profile` and `attributes.autofill` are new (names are my call). The two lookup kinds have no target attribute. An autofill row targets the attribute it fills, so a record has one row per AI attribute.

A row is `pending`, `queued`, `running`, `review`, `applied`, `dismissed`, `no_match`, `failed`, `restricted` or `expired`. A run takes records with no row and retries `failed` and `expired` rows. It leaves the rest alone, so pressing a button twice never pays twice. A `pending` row costs nothing. It becomes `expired` when nobody runs it within 7 days, the longest a Rela card lives (`chat.setup_pending_action_expiry_minutes`, my call).

A row is `review` while anything waits for a member, even when some fields already saved. It is `applied` once nothing waits. An `apply` item carries the row id, the candidate when a name search returned several, an optional list of fields, and a company choice: create, an existing id, or none. Without a field list it saves everything that waits (my call).

The row stores a fingerprint of the inputs it sent, as the pilot's review does. A `no_match` row runs again once the inputs change, such as a new address. A `dismissed` row runs again only when a member asks, and a profile dismissed once is never suggested again. A `restricted` row never runs (my call).

`LinkedInReview` and the `linkedin_approvals` table are deleted. The approvals table had zero rows in production. `linkedin_usage` and `linkedin_suppressions` keep their names (my call): a rename needs the Horizon pause deploy step and changes nothing a member sees.

## The surfaces share six operations

| Surface | Preview (`request`) | Spend (`run`) | Review |
|---|---|---|---|
| Record page | Opening Enrich | Confirm | The card, which polls its row |
| Enrichment page | The Enrich button shows the count and the cost ceiling | Confirm | The review list |
| REST | `POST /v1/enrichments` with `kind` and `record_ids[]` | `POST /v1/enrichments/run` with `ids[]` | `GET /v1/enrichments?status=review`, then `/apply` or `/dismiss` |
| MCP | `request-enrichment-tool` | `run-enrichment-tool` | `list-enrichments-tool`, then apply or dismiss |
| Rela | The tool call | Approving its card | A second, ordinary card |

`HandleEnrichment` loops once for every surface. Today it refuses a caller without a token, and the record page calls the actions behind it. Stage 1 moves the token check into the REST and MCP transports, so the panel uses the same entry. `list` is a query class, because the arch test fails a `List*` class in an `Actions` folder. `GET /v1/enrichments/{id}` stays. The REST shape breaks: ids move from the path into the body. Zero production tokens held `enrichment:use` on 2026-12-16.

REST, MCP and Rela take the two lookup kinds. AI autofill runs from the panel only in this pull request (my call), because its setting lives on the attribute and a token surface for it is a second contract.

## A run is one job per row, and nothing is paid twice

`run` dispatches one job per row on the `imports` lane with one try and a 180 s timeout. The row's status is the only progress record. `TregClient` gains three things it lacks today: an idempotency key per row and step, a branch for HTTP 429, and a cost ceiling for every endpoint in the enum. The production allow-list in `EnrichmentServiceProvider` is built from the enum, and a test reads it, because today an endpoint missing there passes CI and fails live.

The endpoints are `getleadsio.people.enrich.from_email`, `descovo.people.identity.resolve`, `serper.web.search`, `harvestapi.linkedin.user.profile.main`, `getleadsio.companies.enrich`, `crawl4ai.companies.enrich` and `harvestapi.linkedin.company.profile`. Stage 1 takes each cost ceiling from Treg's catalog.

A row the daily cap cannot pay, or that met a 429, goes back to `queued`. An hourly `enrichment:run` dispatches queued rows. The cap is counted per workspace today, in `linkedin_usage`. Stage 1 makes it one counter for the install, because there is one provider wallet.

A spent monthly allowance refuses at `request`. The allowance counts matches, so a miss costs nothing against it. `run` reserves one match per row before it dispatches and returns the reservation on a miss. A row that cannot reserve stays `pending` with an `allowance` error, so a batch never overshoots (my call).

A job acts as the member who asked. An automatic run or a refresh has no such member, so it acts as the workspace owner (my call). The row records the source at request time, because `EnrichmentAccess` reads the request token and a job would see `panel`.

## A person is filled from an address, and each field decides for itself

A person is eligible with an individual address or an existing LinkedIn link. A link means one profile call and no search. Every individual address is tried in order, where the pilot took only the first. The name search runs in two cases, and its match always waits. A person with a full name gets it when every address misses. A person with a full name and a company gets it with no individual address at all. A role address such as `info@` is never sent to a provider, and a person with nothing else is counted as skipped (36 in HQ).

A match writes up to five fields:

| Field | Written when |
|---|---|
| LinkedIn link | The attribute is empty |
| Photo | A photo came back. A copy is stored as the person's avatar |
| Job title | The attribute is empty |
| Name | The current name contains `@` |
| Company | The person has none and the match is exact. Creating a company waits for review |

Name evidence means one of two things. The person's full name equals the profile's first and last name. Or the profile's last name, four letters or longer, appears before the `@` of the address. The link, photo and name save on name evidence. Job title and company save only when the employer agrees too. The profile call returns the employer's name and LinkedIn URL for every match, and GetLeads adds its domain. The employer agrees in three cases. Its domain is the address's domain or one of the company's domains, and a free-mail domain never counts. Its LinkedIn URL is the company's. Or the two names are equal ignoring case and punctuation. When nothing can be compared, both fields wait. The row records which rule saved it.

An exact company match is the employer's LinkedIn URL on a company, then the employer's domain through `CompanyDomainMatcher`, which skips public mail domains. A name alone never links two records.

If more than half of matches wait after the first HQ run, the rule loosens to this: an email or link match saves unless a full name conflicts.

The row also keeps eleven fields for mapping: headline, about, city, region, country, employer, employer URL, employer domain, job start date, seniority and connections.

The photo is downloaded from `media.licdn.com` only, through `SsrfGuard`, with no redirects, a 1 MB cap, a 10 s limit, and JPEG, PNG or WebP only. A failed download never blocks the other fields. It is served by the signed-in route with `private, max-age=86400, immutable`.

## A company is filled from its domain, with no review queue

A company is eligible with a domain or an existing LinkedIn link, never a name alone. Free-mail and shared-host domains are refused. GetLeads is asked first by domain, then Crawl4AI on a miss, then HarvestAPI once for the profile of the page found. A finder's answer counts only when it echoes the domain that was asked, which is why no member has to review it.

Three things are written: the `linkedin` attribute when empty, the name while it still equals the domain label, and the LinkedIn logo when the favicon job found none. Twelve fields are stored for mapping: description, industry, specialities, employee range, employee count, founded year, company type, city, region, country, followers and revenue range.

Employee counts arrive in several shapes ("1 to 10", "11-50 employees", 3). They are normalized into eight ranges: 1-10, 11-50, 51-200, 201-500, 501-1,000, 1,001-5,000, 5,001-10,000 and 10,001+ (my call). A company gets the same "Remove enriched data" action as a person, without the block digests (my call).

On 11 HQ domains, run at no cost on 2026-12-17, GetLeads found 3 of the 9 it was asked. Crawl4AI was tried on 4 of the 6 misses and found 2. Providers outside this chain found 3 more. 7 of the 8 found companies came with a LinkedIn page.

## An attribute says where its value comes from

A custom attribute gains one setting, read from `settings.additional['autofill']` the way `CurrencyFieldSettingsData::fromAdditional()` reads currency settings. CustomAttributes stores it and never interprets it.

```text
Fill automatically   ( Off | From enrichment | With AI )
  From enrichment    Field   [ Headline            v ]
  With AI            Prompt  [ Describe this company in one sentence ]
                     [x] Search the web
```

"From enrichment" names one of the 23 stored fields. An enum in Enrichment owns the fields and the attribute types each accepts. Employee range is a select with seeded options, specialities are tags, and founded year and headcount are numbers. The form refuses a mismatch.

The package's `FieldForm` has no place for the control today, because it renders only per-type settings. CustomAttributes gains one registration hook for an extra form section, in the style of `resolveTenantUsing()`, and Enrichment's provider registers the control (my call). `app/Support/CustomAttributeSettingsSchema.php` owns the setting's rules, so the REST API, MCP and Rela's attribute tools can set it too. "From enrichment" is offered only when the workspace's allowance is above 0.

The Enrichment page lists every stored field with "Add attribute". It creates the attribute through `CreateCustomAttribute` with the right type and the source already set.

A workspace's first lookup run adds a default set the same way, acting as the workspace owner, so enrichment fills useful fields with no setup. Companies get description, industry, location, employee range and founded year. People get location. Location is one text value joined from city, region and country. The workspace records each field it added, so a member who deletes the attribute or switches its source off never sees it again. A field whose mapping already exists is skipped. An install with no enrichment configured never runs a lookup, so it gets none.

A mapped value is written only into an empty value, once, stamped with a new `WriteSource::Enrichment`. A mapping added later fills from the stored profile with no paid call, while the profile exists. Anyone who may manage custom attributes may map.

## AI autofill is one agent whose answer takes the attribute's shape

"With AI" stores a prompt and a web toggle. One agent in Enrichment answers with a value, a confidence and its sources, using structured output shaped by the attribute's type. A select attribute gets one of its options or blank, so it is a classification. A text attribute gets prose, so it is a summary. Prompt templates ("Summarize this record", "Describe this company", "Recent news") stand in for named types.

- It works on text, textarea, number, currency, select, multi-select, tags, toggle, date and link attributes. Never email or phone.
- It reads the record's built-in fields and attribute values. Never notes, emails, encrypted attributes or the stored profile.
- With the web toggle it makes at most 3 searches and 3 page reads. That needs an Anthropic or OpenAI model and the workspace's `ai_settings.webSearch` switch. The toggle on the attribute is the consent.
- The value is stamped `WriteSource::Ai`. It is written only into an empty value. "Run again" replaces a value that autofill itself wrote, and nothing else.
- The agent runs on the cheapest model of one provider, set in `config/enrichment.php` and defaulting to Anthropic, because web search needs Anthropic or OpenAI (my call). Chat's model registry is not consulted.
- Web text is untrusted. The agent has no tool beyond search and fetch, and the answer is validated against the attribute's type and a length cap.

A run charges AI credits through a new contract in `App\Contracts`, which Chat binds to `CreditService` and core defaults to free. The price is today's formula: 1 credit for a plain fill on a base model, up to 7 with web. A blank plain answer is free. The contract takes the model's name, and a model the registry does not list is priced at the base multiplier, as `ModelRegistry::multiplierFor()` does today. A spent balance refuses before the run. A new `AiCreditType::Autofill` case keeps it apart from chat on the usage page.

AI autofill is switched on for HQ only at first (your decision, 2026-12-17). A new `Entitlements::allowsAutofill()` answers HQ only on relaticle.com and yes on a self-hosted install, so opening it to every workspace is one method. The lookup allowance cannot gate it, because autofill uses no lookup provider. Where it is off, the "With AI" choice and the run actions are hidden.

Runs are manual: one record, a selection, or a whole column, with a confirmation that states the credits. Every charge therefore has a member who clicked.

## Automatic runs ship off, and a refresh updates only what nobody edited

A new typed `workspaces.enrichment_settings` column, shaped like `ai_settings`, holds three settings: enrich new people, enrich new companies, and refresh every 3, 6 or 12 months. All are off by default. Owners and admins change them.

- Enrichment's provider listens for a created person or company, as `EmailIntegrationServiceProvider` listens for a saved attribute value. Records from the `sample` and `import` sources are skipped.
- An automatic run uses the eligibility above without the name-only search, which stays manual.
- Switching it on sweeps nothing. A button shows how many records qualify and how much allowance they would use, then queues them.
- A spent allowance stops automatic runs quietly and shows a notice in settings.
- A daily `enrichment:refresh` makes one profile call per matched record. It counts as one match (my call), replaces the stored profile, and fills mapped attributes that are still empty.
- A value is untouched when it still equals what the row's written list says enrichment last wrote, and an attribute value still carries the `enrichment` source. A refresh overwrites an untouched value that changed, stamps it again and appends the new value to the written list. A value a member edited, or one the record no longer holds, stays as it is, and the new value waits as a suggestion.
- A refresh never creates a company. A changed employer that names another company waits for review.
- A changed job title or employer becomes a suggestion in the review list. It is compared with the row's written list, which also covers the name and company columns. Nothing is overwritten.

## Every enriched value is marked, and one action removes them all

Tables tint an enriched cell. Its hover label reads "Filled from enrichment, 12 Dec" or "Filled by AI, 12 Dec", built from the value's own `source` and `updated_at`. The header of an attribute that has a source shows a neutral `sparkles` icon with the tooltip "Enrichment fills this attribute automatically." The record page shows no mark, which keeps it readable. The mark costs no query and disappears when a member edits the value, because `writeCustomAttributeValue()` restamps a changed value.

AI confidence and web sources show in the record's enrichment panel. Enriched values export like any other.

`WriteSource::Ai` already stamps every value Rela wrote after an approval, in every workspace. Those values get the same mark (my call). "Run again" reads the autofill row's written list, so it never replaces a value Rela wrote.

"Remove enriched data" on a record deletes the photo, the stored profile and any waiting match. It undoes each written field that still holds what enrichment wrote: a name goes back to the address it replaced, and a retyped title stays. It sets the row to `restricted`. For a person it also blocks future lookups by digests of the id, every address and the profile URL, never the name. A permanent delete removes the photo and the row and keeps the block digest. The timeline keeps old values for up to 365 days, which the policy already discloses.

A daily command clears a stored profile 12 months after its lookup and the candidates of a review left waiting for 30 days, which then reads `expired`. Rows are never pruned while the record exists, because the write-once rule reads their written list.

## Rela looks records up, and the lookup is approved on its own

Rela gets four tools over the same operations. You added this as stage 10 on 2026-12-17. Chat may use Enrichment, and Enrichment still never uses Chat.

- A lookup tool takes a kind and `ids[]`. Calling it previews for free. Its card names who is looked up, which provider receives what, the cost ceiling and the matches left this month.
- A list tool reads results and waiting matches. It renders a block, or the prompt names it in the no-block list.
- A save tool takes `records[]` and proposes an ordinary card with old and new values.
- A dismiss tool takes `ids[]` and proposes an ordinary card that names each match it drops. You added it on 2026-12-17. It spends nothing, so the plan's approve-all covers it.

The names and numbers in this sketch are examples.

```text
You    find LinkedIn for Dana and Ray
Rela   Look up 2 people
       Sends each email address to GetLeads, through Treg. Up to $0.09. 2 of 500 matches this month.
                                                              [Decline] [Look up]
Rela   Looking them up. Matches that need your eye appear in Enrichment.
You    what did you find?
Rela   Dana matched and saved. Ray needs a look:
       Save match for Ray Okafor
       LinkedIn  (empty) > linkedin.com/in/r-okafor      Job title  (empty) > Founder
                                                              [Discard] [Approve]
```

A lookup spends money outside the workspace, so it is approved on its own, like an email send. `ProposalEntity` gains two cases, and save and dismiss share one of them as two verbs (my call). The lookup case sets `needsOwnApproval()`, and `approvesFromKeyboard()` refuses it, so the plan's approve-all and the keyboard shortcut both skip it.

A lookup works on rows, not records. `PendingActionService` branches it explicitly, as it does for removing sample data, and the three actions join `ALLOWED_ACTION_CLASSES`. The action checks the member's access and the allowance again at approval. Each tool gets a label in the `toolLabels` map.

Rela is offered the tools only in a workspace with an allowance above 0. A turn costs AI credits as usual, and a lookup counts against the match allowance. Running AI autofill stays off Rela (my call). Rela does not speak up when a lookup finishes. The member asks, or opens the page.

## What a member sees on the Enrichment page

The counts in this sketch are examples.

```text
Enrichment                                        312 of 500 matches this month
[ People ] [ Companies ]                              [ Enrich 236 people ]

Needs review (14)
  Ray Okafor    linkedin.com/in/r-okafor   Founder, Halden Solar   [Dismiss] [Save]

Automatic
  Enrich new people        ( off )
  Enrich new companies     ( off )
  Refresh enriched records ( never )

Fields you can add
  Headline         Text      [Add attribute]
  Employee range   Select    [Add attribute]
```

## The published text changes in the same pull request

- Privacy policy: section 3 is rewritten, section 5 gains the two retention periods, and section 10 gains a use, looking up a person the workspace chose to enrich.
- Security page: GetLeads, Serper and Crawl4AI rows are added. `SecurityPageTest` pins the provider names.
- In-app notice: the outside-source line and the ten minutes go, in five locales.

## Ten stages, in commit order

Each stage leaves the suite green, and each is one or a few commits on a new branch from `main`. `feat/person-avatar` is merged and is not reused.

1. **One store.** The `enrichments` table and model replace `LinkedInReview`. The token check moves to the transports, and the daily cap becomes one counter. The endpoint enum, the idempotency key, the 429 branch and the allow-list test land. Operations take lists, `list` is added, and the REST shape changes. One job per row and the hourly `enrichment:run`. The allowance counts matches. `linkedin_approvals` is dropped.
2. **The full person.** The new provider chain, eligibility, per-field saving, the five written fields, the photo download and the stored profile. The Enrichment page gets its run button and review list.
3. **Removal and retention.** "Remove enriched data", the cleanup on permanent delete, and the daily clearing command.
4. **Companies.** The `companies.profile` kind, its three endpoints, the range normalizer and the company card.
5. **Mapping.** The autofill setting on an attribute, the field enum with its accepted types, the presets, `WriteSource::Enrichment` and late mapping from the stored profile.
6. **The marker.** The icon, the tint, the header icon and one new semantic token in `resources/css/theme.css`.
7. **AI autofill.** `Entitlements::allowsAutofill()`, the credit contract and its Chat binding, the agent, the `attributes.autofill` kind, and the record, selection and column runs.
8. **Triggers and refresh.** `enrichment_settings`, the two created listeners, the switch-on button and `enrichment:refresh`.
9. **Published text.** The policy, the security page and the notice in five locales.
10. **Rela.** The four tools, the two `ProposalEntity` cases, the explicit branch in `PendingActionService` and the tool labels.

## What is not verified yet, and the stage that checks it

- The founded year in a real HarvestAPI company answer. Stage 4 makes one call first. If it is absent, founded year comes from Crawl4AI, which returned it in the catalog example.
- One provider returned a company name in capitals. Stage 4 keeps the current name unless the new one differs by more than letter case (my call).
- Web search on the two cheapest models (`claude-haiku-4-5`, `gpt-5.6-luna`), and structured output with web tools in one `laravel/ai` call. The Anthropic gateway builds both in `BuildsTextRequests` and `MapsTools`, and I have not seen them in one request. Stage 7 makes one live call first. The fallback is two calls: research, then shape.
- No builder outside Chat turns a record into prompt text. Stage 7 writes one in Enrichment from the record's fields and attribute values.
- Whether a cell tint reads as noise. Stage 6 is checked in Chromium and WebKit, light and dark. The fallback is an icon in the cell.
- `CompanyDomainMatcher` sits in the email integration package, which has its own feature flag. Stage 2 checks that it works with that flag off. If it does not, the matcher moves to `app/`.
- The size of the review queue. The first HQ run shows it, and the loosened rule in Decision 7 is ready.
- A first mailbox sync creates hundreds of people in a day. With the automatic switch on, that can spend a month's allowance at once. The allowance is the only brake in this design.

## It is done when these hold

- Feature tests through the page, REST, MCP and the commands cover each rule above in both directions: a name match saves and a conflict waits; each field is written only when empty and a typed value survives; a second run spends nothing on decided records; a photo from another host, over the cap or of the wrong type is refused; removal undoes and blocks; the run stops at the daily cap and resumes; a mapped attribute fills once and a late mapping makes no paid call; an AI run charges the stated credits and refuses on an empty balance; an automatic run skips `sample` and `import`; a refresh updates an untouched value and suggests over an edited one.
- A workspace with an allowance of 0 sees no action, route, tool, preset or "From enrichment" choice. A workspace without autofill sees no "With AI" choice and no run action.
- Approving a plan, or pressing its shortcut, never starts a lookup. The email and invitation tests are the model. `tests/Browser/Chat/LoadingShimmerTest.php` passes with the four tools registered.
- Rela's lookup is walked in a real browser on Horizon, the Redis queue and Reverb: ask, approve, ask again, save a match, dismiss a match, and decline.
- The self-hosted build passes with Cloud deleted, with and without a provider token.
- Each migration is rehearsed on anonymized production data, and a second `migrate` is a no-op.
- The record cards, the Enrichment page, the attribute form and the marker are walked in Chromium and WebKit, in light, dark and at a phone width, including the empty states.

## Left to the builder

Column names and indexes, class names now that "Pilot" and "LinkedIn" no longer fit, the Filament components, the labels of the per-item `error` codes, the seeded option colors for employee range, the prompt templates' wording, and where `ProtectLinkedInEdits` goes once more than one field is written.

## Your steps, none of them code

- Email GetLeads about product use, and ask whether enriched values may be exported.
- Get Descovo's written permission before any customer workspace is switched on.
- Send the notice that policy section 11 promises, and decide whether Google must be told about the section 10 change.
- Raise the Treg daily cap for the first HQ run. At $1 a day, 236 people take 2 to 10 days. The ceiling is $10.45 for people and about $1.22 for 217 companies.
- Three small checks were offered and not approved: the free-mail accuracy check (under $1), a 20-person HQ run (about $1), and a 40-company run ($0.50).
