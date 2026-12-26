# Search window and quick actions Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A keyboard window that finds any record by any detail and runs common commands on every page of the app panel.

**Architecture:** One query class owns the search and four surfaces call it. A Livewire component, mounted at the end of the page body, returns rows and side panels as data and hosts the create forms. An Alpine component holds the window's state and filters commands in the browser.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, Alpine, Tailwind 4, Pest 5, PostgreSQL.

**Spec:** `docs/superpowers/specs/2026-12-26-search-and-quick-actions-design.md` (issue #1503)

## Global Constraints

- No new dependency, package, migration or index
- `/` opens search. ⌘K and Ctrl K open quick actions
- 20 rows in the window. 10 per section on the phone Search page. 3 upcoming and 3 recent meetings
- Record search starts 200 ms after the last key
- `SearchRecordsQuery` takes the acting `User` and reads no ambient user, request or workspace
- Copy goes in `lang/{en,de,es,fr,it}/filament/command-menu.php`, with no em-dash
- Meetings and email commands appear only while the `EmailIntegration` feature is active
- A method stays within 60 lines. No comments in tests
- Tailwind classes go in Blade or CSS, never in the script: no stylesheet scans `resources/js/filament`
- After editing `resources/js/filament/*`, run `php artisan filament:assets`
- Commits carry no co-author line

**Test command:** `DB_PORT=5433 DB_USERNAME=postgres RELATICLE_CLOUD=true php -d memory_limit=1G vendor/bin/pest --compact --no-tia <files>`. Browser tests first need `RELATICLE_CLOUD=true node node_modules/vite/bin/vite.js build`.

## Review Focus

- A slow answer for "goo" lands after the answer for "google": the list keeps the results for "google". Task 6
- The search holds `%`, `_`, a backslash or 5,000 characters: it matches literally or finds nothing, and never errors. Task 1
- A member signed in for hours whose session has expired presses Enter on a search: the window shows the failure line, not "No results". Task 6
- A record is deleted by a colleague while its row is on screen: the side panel stays empty and a form does not open against it. Tasks 2 and 5
- A note or a field value holds HTML: the row and the side panel show it as text. Task 2

## Draft code on the branch

Uncommitted drafts exist for `SearchRecordsQuery`, `SearchCrmTool`, `ListMeetingsForDay`, `MeetingsHomeWidget` and `CommandMenu`. Tasks 1 to 3 write their tests against these drafts and correct them. A test that passes at once must first be seen failing with the draft's line removed.

## File structure

| File | Responsibility |
|---|---|
| `app/Queries/Crm/SearchRecordsQuery.php` | Match, rank and limit records |
| `app/Livewire/App/CommandMenu.php` | Rows, side panels, page record |
| `app/Livewire/App/Concerns/ListsCommands.php` | Which commands this member sees |
| `app/Livewire/App/Concerns/MountsCommandForms.php` | Create forms and meeting details |
| `resources/views/livewire/app/command-menu/{index,preview}.blade.php` | The window, a record's side panel |
| `packages/EmailIntegration/resources/views/livewire/partials/meeting-preview.blade.php` | A meeting's side panel |
| `resources/js/filament/command-menu.js` | Window state, keys, filtering |
| `resources/css/filament/app/command-menu.css` | Window styles |

---

### Task 1: One search behind Rela, the MCP server and the phone Search page

**Files:**
- Create: `app/Queries/Crm/SearchRecordsQuery.php`, `tests/Feature/CRM/SearchRecordsQueryTest.php`
- Modify: `packages/Chat/src/Tools/SearchCrmTool.php`, `app/Mcp/Tools/SearchTool.php`, `app/Filament/Pages/Search.php`, `resources/views/filament/pages/search.blade.php`, `lang/*/filament/panel.php` (`phone.hint`, `phone.none`)
- Test: also `tests/Feature/Chat/SearchCrmToolTest.php`, `tests/Feature/Mcp/SearchFetchToolsTest.php`, `tests/Feature/Filament/PhoneShellTest.php`

**Interfaces:**
- Produces: `SearchRecordsQuery::get(User $user, string $search, list<CrmEntity> $entities, int $limit): Collection<int, Model>`, ranked across types. A blank search returns the records changed last
- Produces: `SearchRecordsQuery::forEntity(User $user, CrmEntity $entity, string $search, int $limit): Collection<int, Model>`

- [ ] **Step 1: Write the failing tests** in `SearchRecordsQueryTest.php`

```php
it('finds a record by any detail', function (string $search, string $expected): void { /* names === [$expected] */ })->with([
    'email' => ['maya@halden', 'Maya Patel'],
    'domain' => ['halden.test', 'Halden Solar'],
    'phone in another format' => ['(248) 594-9122', 'Maya Patel'],
    'job title' => ['Procurement', 'Maya Patel'],
    'note body' => ['inverter', 'Site visit'],
]);
it('finds a record by its id');                        // search = $company->id, names === ['Halden Solar']
it('orders exact, then prefix, then contained, then other matches');
// companies: 'Nova', 'Nova Labs', 'Casa Nova', 'Orbit' with domain nova.test
// names === ['Nova', 'Nova Labs', 'Casa Nova', 'Orbit']
it('puts the record changed last first among equals');
it('treats wildcards as text and survives long input'); // '%', '_', '\\' => []; str_repeat('a', 5000) => []
it('leaves out other workspaces and deleted records');
it('ignores an attribute that is switched off');         // job_title inactive, search 'Procurement' => []
it('returns nothing to a user the policy denies');      // unverified email => []
```

- [ ] **Step 2: Run them.** Expected: FAIL where the draft is wrong or its line is removed
- [ ] **Step 3: Correct `SearchRecordsQuery`** until they pass
- [ ] **Step 4: Write the failing phone tests** in `PhoneShellTest.php`: `it('finds a person by email on the search page')`, and `it('keeps a section for notes when many companies match')` with 12 matching companies and 1 matching note, expecting 10 company rows and the note
- [ ] **Step 5: Switch `Search::getViewData()`** to `forEntity($user, $entity, $search, 10)` for each `CrmEntity` case. The view loops over `groups` as `array<string, Collection<int, Model>>`, keyed by plural label, and includes `filament.app.phone-record-row`. Remove `foundRecords()` and the `GlobalSearchResult` branch. The hint and the empty line now say emails, domains and phone numbers are searched too
- [ ] **Step 6: Move the MCP `SearchTool`** onto `forEntity()`. Keep the view check, `truncated` and the snippets, and delete its `matches()`, `orMatchesCustomAttributes()` and `relationshipSlot()`. Add `it('returns the closest name first')` to `SearchFetchToolsTest.php`
- [ ] **Step 7: Run the five test files.** Expected: PASS, with the 12 `SearchCrmToolTest` tests unchanged
- [ ] **Step 8: Commit** `feat(search): match every detail of a record, in one query`

### Task 2: Rows and the record side panel

**Files:**
- Create: `app/Livewire/App/CommandMenu.php`, `resources/views/livewire/app/command-menu/preview.blade.php`, `lang/*/filament/command-menu.php`, `tests/Feature/Filament/CommandMenuTest.php`

**Interfaces:**
- Consumes: Task 1
- Produces: `CommandMenu::records(string $search, bool $onlyLinkable = false): list<RecordRow>` and `CommandMenu::preview(string $type, string $id): ?string`, both `#[Async] #[Renderless]`
- Produces: `RecordRow = array{key: string, kind: 'record', type: string, id: string, name: string, html: string, hint: ?string, label: string, favorite: bool, url: ?string, linkable: bool, copy: ?string}`
- Produces: `protected findRecord(?string $type, ?string $id): ?Model`, null when deleted, foreign or not viewable

- [ ] **Step 1: Write the failing tests**, calling the component's methods and reading what they return

```php
it('lists recently opened records first, then recently changed ones');  // opened 'Kovra', changed 'Halden' => names start ['Kovra', 'Halden']
it('describes a row');            // hint 'halden.test', label 'Company', favorite true, copy 'halden.test', url = view page
it('offers only companies, people and opportunities to link');          // records('', true): types never 'task' or 'note'
it('loads twenty rows without a query per row');                        // query count for 20 people === count for 2
it('shows the filled attributes and the owner of a record');            // sees owner name and domain, not the empty LinkedIn label
it('leaves encrypted attributes out of the side panel');
it('shows markup in names and values as text');                         // name '<b>Halden</b>' => contains '&lt;b&gt;'
it('has no side panel for a deleted or foreign record');                // preview() === null
```

- [ ] **Step 2: Run.** Expected: FAIL
- [ ] **Step 3: Finish `CommandMenu`.** `preview()` takes values from `ValueResolvers::resolve()`, so choices read as labels. Dates use the viewer's timezone, amounts use `CustomAttribute`'s own currency formatting, rich text goes through `PlainText::fromHtml()` cut to 160 characters, and linked records show as names. Only `http`, `https` and `mailto` become links. Icons come from `CustomAttributeType::icon()`
- [ ] **Step 4: Run.** Expected: PASS
- [ ] **Step 5: Commit** `feat(search): describe found records for the search window`

### Task 3: Upcoming and recent meetings

**Files:**
- Modify: `packages/EmailIntegration/src/Services/ListMeetingsForDay.php`, `packages/EmailIntegration/src/Livewire/MeetingsHomeWidget.php`, `app/Livewire/App/CommandMenu.php`
- Create: `packages/EmailIntegration/resources/views/livewire/partials/meeting-preview.blade.php`
- Test: `tests/Feature/Filament/CommandMenuMeetingsTest.php`, `tests/Feature/CalendarIntegration/MeetingsHomeWidgetTest.php`

**Interfaces:**
- Produces: `ListMeetingsForDay::upcoming(User $user, int $limit)` and `recent(User $user, int $limit): Collection<int, Meeting>`, `find(User $user, string $meetingId): ?Meeting`
- Produces: `CommandMenu::meetings(): list<MeetingRow>`, `#[Async] #[Renderless]`, with `MeetingRow = array{key: string, kind: 'meeting', type: 'meeting', id: string, name: string, icon: string, hint: string, isPast: bool}`
- `CommandMenu::preview('meeting', $id)` returns the meeting's side panel

- [ ] **Step 1: Write the failing tests**, with the clock at `2026-09-09 15:00:00`

```php
it('lists three upcoming meetings, soonest first, and three recent, latest first');
it('counts a meeting in progress and an all-day meeting today as upcoming');
it('lists a meeting synced from two mailboxes once');         // same ical_uid and start
it('hides a meeting the member may not see');
it('shows the time, the reply and the guests in the side panel');
it('lists no meetings while the email feature is off');       // meetings() === []
```

- [ ] **Step 2: Run.** Expected: FAIL
- [ ] **Step 3: Implement**, with `MeetingsHomeWidget::resolveVisibleMeeting()` calling `find()`
- [ ] **Step 4: Run both files.** Expected: PASS
- [ ] **Step 5: Commit** `feat(search): list upcoming and recent meetings for quick actions`

### Task 4: Commands and help

**Files:**
- Create: `app/Livewire/App/Concerns/ListsCommands.php`
- Modify: `app/Livewire/App/CommandMenu.php`, `lang/*/filament/command-menu.php`
- Test: `tests/Feature/Filament/CommandMenuTest.php`

**Interfaces:**
- Produces: `commands(): list<Command>` with `Command = array{id: string, group: string, label: string, icon: string, keys: list<string>, run: Run}`
- `Run` is one of `{do: 'visit', url: string, newTab: bool}`, `{do: 'dispatch', event: string}`, `{do: 'form', name: string, linksRecord: bool}`, `{do: 'search'}`, `{do: 'favorite'}` or `{do: 'copyLink', url: string}`
- Command ids: `create-task`, `create-note`, `create-company`, `create-people`, `create-opportunity`, `search`, `ask`, `compose`, `invite`, `meetings`, `go-<slug>`, `settings`, `help-center`, `support-<type>`, `copy-link`, `favorite`

- [ ] **Step 1: Write the failing tests**

```php
it('lists every command to an owner');                      // ids contain the create, go, invite and help commands
it('hides commands a viewer may not use');                  // no 'create-*', no 'invite'
it('hides email commands while the email feature is off');  // no 'compose', no 'meetings'
it('puts the open record first on its page');               // first group label is 'Halden Solar'; ids start create-task, create-note
it('has no record group on a list page');
it('lists the support entries the user menu shows');
it('toggles a favorite');                                   // toggleFavorite() twice: 1 row, then 0; dispatches 'refresh-favorites'
```

- [ ] **Step 2: Run.** Expected: FAIL
- [ ] **Step 3: Implement.** Go-to entries come from `Records::destinations()` plus Home and Tasks. Support entries come from `Filament::getUserMenuItems()` whose name starts with `support_`. The help center link uses `DocUrl::area(DocUrl::HELP)`. Invite dispatches `open-invite-workspace-members`, ask dispatches `chat:open-panel`, compose dispatches `composer:open`, or visits `EmailAccountsPage` without a mailbox. `toggleFavorite(): bool` acts on the page record through `AddFavoriteRecord` and `RemoveFavoriteRecord`
- [ ] **Step 4: Run.** Expected: PASS
- [ ] **Step 5: Commit** `feat(search): list quick actions and help for each member`

### Task 5: Create forms over any page

**Files:**
- Create: `app/Livewire/App/Concerns/MountsCommandForms.php`
- Modify: `app/Livewire/App/CommandMenu.php`
- Test: `tests/Feature/Filament/CommandMenuFormsTest.php`

**Interfaces:**
- Consumes: `findRecord()` from Task 2, `ListMeetingsForDay::find()` from Task 3
- Produces: Filament actions `createTask`, `createNote`, `createCompany`, `createPeople`, `createOpportunity`, taking arguments `{name?: string, type?: string, id?: string}`, and `openMeeting(string $id): void`

- [ ] **Step 1: Write the failing tests**

```php
it('opens a create form with the typed name and the usual defaults');  // createCompany(name: 'google'): name 'google', account_owner_id = the member
it('links a new note to the chosen record');                          // note's companies === [Halden Solar]
it('links a new task to the chosen record');
it('creates a note without a record');
it('links nothing when the chosen record belongs to another workspace');
it('refuses a create form to a viewer');                              // assertActionHidden
it('opens a new company on its own page');                            // redirects to the view URL
it('tells a new assignee about their task');                          // same notification as the task list
it('opens a visible meeting and refuses another');                    // 404 for a hidden one
```

- [ ] **Step 2: Run.** Expected: FAIL
- [ ] **Step 3: Implement.** Each action uses its resource's form with `columns(2)`, and tasks use `CreateTaskAction`. `mountUsing()` fills the defaults first, then calls `fillPartiallyWithoutLoadingStateFromRelationships()` with the name and with `relations` as `["{$type}:{$id}"]`, because `LinkedRecordsSelect` clears a prefilled value when it loads relationships
- [ ] **Step 4: Run.** Expected: PASS
- [ ] **Step 5: Commit** `feat(search): create and link records from quick actions`

### Task 6: The window

**Files:**
- Create: `resources/views/livewire/app/command-menu/index.blade.php`, `resources/js/filament/command-menu.js`, `resources/css/filament/app/command-menu.css`, `tests/Browser/Panel/CommandMenuTest.php`
- Modify: `resources/css/filament/app/theme.css` (import; drop the search input rules), `app/Providers/AppServiceProvider.php` (`registerPanelScripts()`), `app/Providers/Filament/AppPanelProvider.php` (body-end hook for a member with a workspace; remove the three `globalSearch*` calls), `resources/views/filament/app/sidebar.blade.php` (button), `packages/Chat/resources/views/livewire/app/chat/chat-sidebar-nav.blade.php` (remove the `n` branch), `app/Filament/Resources/{Company,People}Resource.php` (remove the unused global search title and query overrides)
- Test: also `tests/Feature/Filament/AppPanelChromeTest.php`, `tests/Feature/Filament/App/Components/RecordChipTest.php`

**Interfaces:**
- Consumes: `records()`, `meetings()`, `preview()`, `commands()`, the Task 5 actions
- Produces: `Alpine.data('commandMenu', ...)` with `open(mode: 'search' | 'actions')`, `close()`, `run(item, newTab = false)`, `goTo(step)`. Window event `command-menu:open` with `{mode}`
- Hooks for tests: `[data-command-menu]`, `[data-command-row="<key or id>"]`, `[data-command-preview]`

- [ ] **Step 1: Write the failing browser tests**

```php
it('opens search with the slash key and from the sidebar');
it('opens quick actions with the command key and finds records there too');
it('moves with the arrows, shows the highlighted record and opens it with enter');
it('opens the record in a new tab with command and enter');
it('keeps the newest results when an older search answers late');  // hold back the first records() reply in the page, then release it
it('says a search failed and offers to try again');                // abort the update request: sees the failure line, not the empty line
it('leaves slash, t and n alone while typing and while a dialog is open');
it('returns focus to where it was on escape');
it('hands the typed text to the assistant with tab');              // URL carries ?prompt=
it('keeps the window inside a 768 by 600 screen');
```

- [ ] **Step 2: Run.** Expected: FAIL
- [ ] **Step 3: Implement.** The window sits in a `wire:ignore` element so mounting a form does not reset it. Each search carries a request number and an answer with an older number is dropped. In quick actions, matching commands come before records, so late records never move the highlighted command. `/` accepts Shift, because some layouts need it. The shortcut guard is the one in `chat-sidebar-nav.blade.php`. The dialog follows `_switcher.blade.php`: `role="dialog"`, `x-trap`, a combobox input and a listbox
- [ ] **Step 4: Move the affected tests.** `AppPanelChromeTest` expects one search button in the sidebar row and no Filament search. The two global search tests in `RecordChipTest` keep their names and read `CommandMenu::records()`
- [ ] **Step 5: Build, publish assets, run all four files.** Expected: PASS
- [ ] **Step 6: Commit** `feat(search): open search and quick actions from the keyboard`

### Task 7: Second steps and record actions

**Files:**
- Modify: `resources/views/livewire/app/command-menu/index.blade.php`, `resources/js/filament/command-menu.js`, `resources/css/filament/app/command-menu.css`, `lang/*/filament/command-menu.php`
- Test: `tests/Browser/Panel/CommandMenuStepsTest.php`

**Interfaces:**
- Consumes: `goTo(step)`, with `step` one of `null`, `'link'`, `'create'`

- [ ] **Step 1: Write the failing browser tests**

```php
it('picks a record for a new note with n and opens the form with it linked');
it('creates a note without a record');
it('skips the picker on a record page');
it('goes back to quick actions from the picker');
it('asks for the type, then opens the form with the typed name');
it('lists the actions of the highlighted record with the command key');  // open, new tab, copy domain, create task, create note
it('offers only open and new tab for a task');
it('copies the domain of the highlighted company');
it('closes the menu, then the step, then the window with escape');
it('opens the task form with t');
```

- [ ] **Step 2: Run.** Expected: FAIL
- [ ] **Step 3: Implement**
- [ ] **Step 4: Run both browser files in Chromium, then with `--browser safari`.** Expected: PASS
- [ ] **Step 5: Commit** `feat(search): link a record to a new note and act on found records`

### Task 8: Help page, speed and the final check

**Files:**
- Modify: `packages/Documentation/resources/content/{,de/,es/,fr/,it/}help/getting-started/find-anything-with-search-and-filters.md`

- [ ] **Step 1: Rewrite the search section** in five languages: both ways in, what search matches, `N`, `T`, Tab and the phone page. Set `updated`, then run `php artisan docs:stamp-translations`. The page's search screenshot shows the old field, so replace it with one from the demo workspace
- [ ] **Step 2: Measure** `SearchRecordsQuery::get()` on the 460,000-value workspace for `com`, `example`, `acme` and `zzqqx`, five runs each, with the index from the other branch ignored. Record the median. Above 600 ms, name the index that would help in the pull request
- [ ] **Step 3: Look at it** in the real app: light and dark at 1440 and 768, the phone Search page at 393, an empty workspace, a member with the viewer role, and Rela answering a search with Horizon and Reverb running
- [ ] **Step 4: Run the gates:** Pint, Rector, PHPStan, `composer test:lint`, `composer test:arch`, and every test file named in this plan
- [ ] **Step 5: Commit** `docs(help): explain the search window and quick actions`

The push and the pull request wait for the user's word.
