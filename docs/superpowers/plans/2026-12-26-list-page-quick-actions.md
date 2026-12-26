# Quick actions on list pages Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** On a list page, ⌘K offers actions for the open view and the page.

**Architecture:** The favorites code learns to hold a `SavedView`. The page marks its own buttons with `data-` hooks. When the window opens, its script reads those hooks, shows the rows whose button exists and presses that button when a row is chosen.

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, Alpine, Pest 5, PostgreSQL.

**Spec:** `docs/superpowers/specs/2026-12-26-list-page-quick-actions-design.md`

## Global Constraints

- No migration, index, dependency or package
- Copy goes in `lang/{en,de,es,fr,it}/filament/command-menu.php`. Reuse `favorites.actions.*`, `filament/panel.tables.views.add_column` and `filament/actions/mass-send.label`. No em-dash
- Tailwind classes go in Blade or CSS, never in the script
- After editing `resources/js/filament/*`, run `php artisan filament:assets` and commit both copies
- A method stays within 60 lines. No comments in tests. No new PHPStan ignores
- Commits carry no co-author line

**Test command:** `DB_PORT=5433 DB_USERNAME=postgres RELATICLE_CLOUD=true php -d memory_limit=1G vendor/bin/pest --compact --no-tia <files>`

## Review Focus

- The member switches view without a page load, then opens the window: the group names the new view. Task 3
- The view is deleted in another tab and still open here: choosing Add to favorites answers 404 and adds nothing. Task 1
- Another member's view ID is sent to the favorite method: refused. Task 1
- A view name holds HTML: the sidebar and the window show it as text. Tasks 1 and 3
- A record page also has tables with an Add column button: the list groups stay off it. Task 3

---

### Task 1: Favorite a saved view

**Files:**
- Modify: `app/Models/Favorite.php`, `app/Actions/Favorites/AddFavoriteRecord.php`, `app/Actions/Favorites/RemoveFavoriteRecord.php`, `app/Actions/Views/DeleteSavedView.php`
- Modify: `app/Livewire/App/Concerns/ListsCommands.php`
- Test: `tests/Feature/Favorites/FavoriteViewsTest.php` (create)

**Interfaces:**
- Produces: `Favorite::ownedFor(User, Company|People|Opportunity|SavedView): ?Favorite`
- Produces: `AddFavoriteRecord::execute(User, Company|People|Opportunity|SavedView, ?Favorite): Favorite` and the same union on `RemoveFavoriteRecord`
- Produces: `CommandMenu::setFavorite(bool $isFavorite, ?string $viewId = null): void`, `CommandMenu::isFavorite(?string $viewId = null): bool`. A null `$viewId` means the page's record, as today

- [ ] **Step 1: Write the failing tests**, through `livewire(CommandMenu::class)`:
  - `it('adds and removes a saved view')`: `setFavorite(true, $view->getKey())` leaves one `Favorite` with `record_type = 'saved_view'`, `isFavorite($view->getKey())` is true, both events are dispatched, and `setFavorite(false, …)` leaves none
  - `it('refuses a view of another member')`: 404 for a colleague's view in the same workspace, and no row
  - `it('refuses a deleted view')`: 404, and no row
  - `it('forgets the favorite when the view is deleted')`: `DeleteSavedView` leaves no `Favorite`
- [ ] **Step 2: Run them.** Expected: FAIL, `setFavorite()` takes one argument
- [ ] **Step 3: Implement.** `setFavorite` and `isFavorite` resolve the subject in one private method `favoriteSubject(?string $viewId): Company|People|Opportunity|SavedView|null`, which finds a view through `SavedView::query()` limited to the user and the current workspace. `AddFavoriteRecord` checks `trashed()` only for a record. `DeleteSavedView` deletes the view and its favorites in one transaction
- [ ] **Step 4: Run them with `tests/Feature/Favorites`.** Expected: PASS
- [ ] **Step 5: Commit** `feat(favorites): keep a saved view as a favorite`

### Task 2: Show favorite views in the sidebar

**Files:**
- Modify: `app/Support/CanonicalRecordUrl.php`, `packages/Chat/src/Support/RecordReferenceResolver.php`
- Modify: `resources/views/livewire/app/favorites-sidebar-nav/favorite.blade.php`, `app/Livewire/App/FavoritesSidebarNav.php`, `app/Filament/Concerns/ManagesSavedViews.php`
- Test: `tests/Feature/Favorites/FavoriteViewsTest.php`, `tests/Browser/Panel/FavoritesDragTest.php` (run only)

**Interfaces:**
- Consumes: Task 1
- Produces: `CanonicalRecordUrl::savedView(SavedView $view, Workspace $workspace): ?string`, the list page address with `?view=<id>`. A board view opened there is already sent to its board

- [ ] **Step 1: Write the failing tests**:
  - `it('lists a favorite view that opens the view')`: the sidebar shows the view's name and a link ending in `/companies?view={id}`
  - `it('shows a view name as text')`: a view named `<b>Q4</b>` renders escaped
  - `it('removes a favorite view from the sidebar')`: `removeFavorite($favorite->getKey())` leaves none
  - `it('refreshes the sidebar when a view is renamed or deleted')`: both actions on `ListCompanies` dispatch `refresh-favorites`
- [ ] **Step 2: Run them.** Expected: FAIL, the row reads a title column from a null entity
- [ ] **Step 3: Implement.** For a view the row takes its name from `name`, its icon from its entity and its link from `savedView()`. `RecordReferenceResolver::savedViewUrl()` calls the same method
- [ ] **Step 4: Run them with `tests/Feature/Favorites`, `tests/Browser/Panel/FavoritesDragTest.php` and the chat link tests** (`grep -rl RecordReferenceResolver tests`). Expected: PASS
- [ ] **Step 5: Commit** `feat(favorites): list favorite views in the sidebar`

### Task 3: List page rows in the window

**Files:**
- Modify: `resources/views/filament/app/view-switcher.blade.php`, `app/Filament/Concerns/HasViewSwitcher.php`, `packages/EmailIntegration/src/Filament/Actions/MassSendBulkAction.php`
- Modify: `app/Livewire/App/Concerns/ListsCommands.php`, `resources/js/filament/command-menu.js`, `public/js/app/command-menu.js`, `resources/views/livewire/app/command-menu/index.blade.php`
- Modify: `lang/{en,de,es,fr,it}/filament/command-menu.php` (`commands.create_view`: "Create view", `window.selected`: ":count selected", `window.choose_attribute`: "Choose an attribute")
- Test: `tests/Browser/Panel/CommandMenuListPageTest.php` (create)

**Interfaces:**
- Consumes: `setFavorite`, `isFavorite` from Task 1
- Produces: page hooks. On the switcher's trigger: `data-page-label` (the plural name of the page) and `data-view-id` (empty for a built-in view), beside today's `data-active-view`. On buttons: `data-create-view`, `data-mass-send`, and today's `data-add-column-item` rows of the Add column menu
- Produces: a command whose `run` is `{ do: 'press', target: '<selector>' }`, and a window step named `column`

- [ ] **Step 1: Write the failing browser tests**:
  - `it('opens the create view form')`: ⌘K, click `create-view`, the form is visible
  - `it('adds a hidden attribute as a column')`: hide a column, ⌘K, click `add-column`, type part of its name, Enter, and the table shows the column
  - `it('creates an attribute from the add column step')`: the last row stays while the typed text matches nothing, and opens the create attribute form
  - `it('goes back from the add column step')`: Escape returns to the quick actions with the window open
  - `it('names the open view and keeps it as a favorite')`: open a saved view from the switcher without a page load, ⌘K shows its name as a group, click `favorite`, the sidebar shows the view, and ⌘K now offers Remove from favorites
  - `it('offers no favorite on a built-in view')`: no `favorite` row, while `create-view` shows
  - `it('emails the selected rows')`: no `send-email` row at first. Select two people, ⌘K shows it with "2 selected", and choosing it opens the composer
  - `it('keeps the list actions off a record page')`: no `create-view` or `add-column` row on a company page
  - `it('hides what a viewer may not do')`: a viewer sees `add-column` only when the page offers it, and never a row whose button is missing
- [ ] **Step 2: Run them.** Expected: FAIL, no such rows
- [ ] **Step 3: Implement.**
  - The server sends the row templates with every page. The script's `open()` reads the switcher's trigger into `page: { label, viewId, viewName, selected }`, or null when there is none
  - `commandRows` puts the view group and the page group after the meetings, keeps a `press` row only while its button is on the page, and shows `ask` in the view group instead of Other
  - `send-email` also needs `selected > 0`, read with `Alpine.$data(button).getSelectedRecordsCount()`
  - `press` closes the window first, then clicks the button on the next tick
  - The `column` step turns each `data-add-column-item` into a `press` row. The create attribute row opens the page's own form and skips the text filter
  - `syncFavorite()` also runs on `open()` when a saved view is open, and passes `viewId`
- [ ] **Step 4: Publish the script, run the new file and both existing window files in Chromium and with `--browser safari`.** Expected: PASS
- [ ] **Step 5: Commit** `feat(search): act on the open view from quick actions`

### Task 4: Help pages and the final checks

**Files:**
- Modify: `packages/Documentation/resources/content/{,de/,es/,fr/,it/}help/getting-started/find-anything-with-search-and-filters.md`

- [ ] **Step 1:** Add to the quick actions part: "On a list, the window also offers actions for the open view: add it to your favorites, create a view, add a column or email the rows you selected." Translate it, then run `php artisan docs:stamp-translations --path=help/getting-started/find-anything-with-search-and-filters`
- [ ] **Step 2:** Run `HelpContentIntegrityTest`, `DocsTranslationParityTest`, `tests/Arch`, PHPStan, Rector and `composer test:lint`. Expected: PASS, apart from the known local `feed.blade.php` parse error
- [ ] **Step 3:** Screenshot the window on Companies in light and dark, and the sidebar with a favorite view. Look at each
- [ ] **Step 4: Commit** `docs(help): explain quick actions on lists`
