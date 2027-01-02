# Search window and quick actions

Design and implementation in one place. Issue: #1503. Pull request: #1507. The list page work came in through #1510, which was merged into its branch.

# Part 1: Design

## Why

⌘K focused a sidebar field that matched only names and titles. An email, a domain or a phone number found nothing, and no command could be run from the keyboard. On a list page, a member had to reach for the mouse to save a view, add a column or email the selected rows.

## Goals

- Find a record by any detail a person would type
- Reach common commands from the keyboard on any page of the app panel
- One search behind the window, the phone Search page, Rela and the MCP server

## One window, two ways in

| Way in | Opens with | Finds |
|---|---|---|
| `/` | Records: recently opened first, then recently changed | Records |
| ⌘K, Ctrl K, or the sidebar search bar | Meetings, quick actions, help | Quick actions, help and records |

### Search

- Matches names, titles, emails, domains, phone numbers in any format, record IDs and text attributes, note bodies and task descriptions included
- Never matches an attribute that is switched off, option IDs, rich text markup or the IDs of linked records
- Order: exact name or ID, then names that start with the text, then names that contain it, then other matches. Ties go to the record changed last
- Shows up to 20 records of the open workspace that the member may view
- A row shows the avatar, the name, an email, domain or company, the record type in plain text, and a Favorite badge when it is one
- `/` always ends with "Create “google” as a new record". ⌘K offers it only when no record matches. It asks for the type, then opens that type's form with the name filled in. Nothing is saved until the member saves the form. A new company, person or opportunity then opens on its own page. A new task or note leaves the member where they were
- When nothing matches at all, an icon and a message fill the window, with that offer as a button below them

### Side panel

- A record shows the record page's own fields in two columns: the owner with a photo, links with a copy button, the stage as a badge. A person also shows their company, and an opportunity its company and point of contact. Linked records open when clicked
- Empty and encrypted attributes stay out
- A note's text takes the full width, without a label
- A meeting shows its time, the member's reply and its guests
- A command shows no side panel
- A panel that takes longer than 150 ms to load shows a spinner with the text "Loading…" in place of the previous record
- The first row starts highlighted. Hovering a row changes nothing in the panel. A click highlights a row and shows its panel, and a click on the highlighted row opens it. A command runs on the first click, and so does any row where the window is too narrow for the panel. ⌘-click opens a record in a new tab at once

### Quick actions

- **Meetings:** up to 3 upcoming and 3 recent. Enter opens the meeting details, which hold the reply buttons. "View upcoming meetings" goes to the Meetings section of Home. On Home it scrolls there and flashes the section, without a reload. A meeting in progress and an all-day meeting today count as upcoming. A meeting synced from several mailboxes is listed once. The group needs a connected mailbox and the email feature
- **This record:** on a company, person or opportunity page: create task, create note, write email, copy link, add to or remove from favorites
- **This list:** see the next section
- **Create:** task, note, company, person, opportunity
- **Go to:** Home, each record list, Emails, settings
- **Other:** search records, ask Rela, write email, invite teammates. Without a mailbox, "Write email" goes to the page that connects one
- **Help:** the help center and the support entries of the user menu. They open in a new tab

A command the member may not use is not listed. Typed text finds a command from the start of its words or its group's words, so "inv" finds "Invite teammates" and "vite" does not. The two groups of a list page match by the command's own words only.

### Quick actions on a list page

Two groups follow the meetings. The first carries the name of the open view, the second the name of the page. The first shows only when it has a row.

| Row | Shows when | Does |
|---|---|---|
| Add to favorites, Remove from favorites | The open view is one the member saved | Adds or removes the view in the sidebar's Favorites |
| Ask Rela | Always. It moves here from Other, into the page's group | Opens the Rela panel beside the list |
| Send email | Rows are selected and the page can email them | Opens the email composer for the selected rows |
| Create view | The page can save its current state | Opens the "Create view" form |
| Add column | The table can add a column. A board cannot | Asks for the attribute inside the window, then shows it as a column. "Create attribute" comes last |

A favorite view sits in the sidebar with the records, moves into folders, opens the view, and is marked while it is open. Renaming the view renames it there. Deleting the view removes it.

### Actions on a highlighted record

⌘K inside the window opens a menu: open, open in a new tab, copy domain or email, create task, create note. A task or a note offers only the first two.

### Create note

`N`, or "Create note", asks for a company, person or opportunity, or "Create without a record". The note form then opens with that record linked. On a record page that step is skipped.

### Keys

| Key | Does |
|---|---|
| `/` | Search |
| ⌘K, Ctrl K | Quick actions. With a record highlighted, its actions |
| `T` / `N` | Create task / create note |
| Up, Down, Enter | Move and run |
| ⌘Enter | Open the record in a new tab |
| Tab | Open a new chat with the typed text in the message box. The member sends it |
| Escape | Close the menu, then the step, then the window |

`/`, `T` and `N` do nothing while a member types in a field, a dialog is open or the Rela panel is open. `N` used to start a chat and no longer does. `C` still writes an email and ⌘J still opens Rela.

### Errors and accessibility

- A failed search says so and offers to try again. A page whose session has expired offers a reload, because trying again cannot work
- Enter pressed before the results arrive opens the first one when they do
- The window is a labelled dialog that keeps the focus inside and returns it on close. The list is a listbox, and the number of results is announced

### Phones

A phone has no window. Its Search page keeps its design and gets the new results: one section per record type, with up to 10 records each, so a common word cannot let companies hide every note. Email templates left its results, because they are not CRM records. Its Records page lists favorite views too.

## Decisions

| Question | Chosen | Instead of |
|---|---|---|
| The window | Our own | Restyling Filament's search, which fights commands and steps. Loading every record into the browser, which is slow and goes stale |
| List page rows | The window presses the page's own button, so the page keeps its permission checks | The window running each action itself, with a second copy of every check. The server listing rows for an address, which does not change with the view or the selection |
| Favorites | Saved views only | Built-in views, which the sidebar already links to |
| Ask Rela on a list | Opens the panel and passes nothing | Telling Rela the open view and filters, which changes its prompt and needs an evaluation run |
| Side panel | The record page's fields, in two columns | One column, which shows fewer fields at once |

## Not included

- A larger note editor with templates and meeting links
- Merging records, until #885 ships
- Rela knowing which view and filters are open
- A switch to add several columns in a row
- Replying to a meeting from the side panel
- A new database index, migration, dependency or package

# Part 2: Implementation

## Where things live

| File | Owns |
|---|---|
| `app/Queries/Crm/SearchRecordsQuery.php` | Matching, ranking and limiting records |
| `app/Livewire/App/CommandMenu.php` | Rows, side panels and the page's record |
| `app/Livewire/App/Concerns/ListsCommands.php` | Which commands a member sees, and favorites |
| `app/Livewire/App/Concerns/MountsCommandForms.php` | Create forms and meeting details |
| `resources/views/livewire/app/command-menu/` | The window and a record's side panel |
| `resources/js/filament/command-menu.js` | Window state, keys, filtering, list page rows |
| `resources/css/filament/app/command-menu.css` | Window styles |
| `resources/views/filament/app/sidebar.blade.php` | The search bar that opens the window |
| `app/Filament/Pages/Search.php` | The phone Search page |
| `app/Filament/Concerns/HasViewSwitcher.php`, `resources/views/filament/app/view-switcher.blade.php` | What a list page tells the window about its open view |
| `app/Support/CanonicalRecordUrl.php` | Links to records and saved views |
| `app/Actions/Favorites/`, `app/Models/Favorite.php`, `app/Livewire/App/FavoritesSidebarNav.php` | Favorites, saved views included |
| `packages/EmailIntegration/src/Services/ListMeetingsForDay.php` | Upcoming, recent and single meetings |
| `packages/EmailIntegration/resources/views/livewire/partials/meeting-preview.blade.php` | A meeting's side panel |

## How it works

### One search

The window, `App\Filament\Pages\Search`, Rela's `SearchCrmTool` and the MCP `SearchTool` all call `SearchRecordsQuery`. The two tools each held a copy of the matching code, and the copies had drifted. The query takes the acting `User` and reads no ambient user, request or workspace. The text is cut at 255 characters.

Rela and the MCP server keep the shape of their replies, and MCP keeps its text snippets. Best match first replaced MCP's alphabetical order. Matches are filtered to the member's workspace by the query itself, and a record type the member may not view returns nothing.

### The window

- `CommandMenu` is mounted once at the end of the page body. It returns rows and side panels without rendering itself again, and hosts the create forms so they open over any page
- Commands filter in the browser. Records come from the server 200 ms after the last key. A late answer to an older search is dropped
- A failed search says so and offers to try again. It never claims that nothing was found
- Filament's own search is off in the app panel, and the sidebar field is a button that opens the window
- Create forms are the existing resource forms, so permissions, defaults and notifications stay the same. "Create another" keeps the linked record. A record that was deleted or belongs to another workspace is not linked
- The resources lost their `getGlobalSearch*` methods, which nothing calls any more

### The side panel

`CommandMenu::details()` builds a schema from `RecordDetails::entries()` and the record page's `nativeDetailEntries()`, so a value looks and copies the same in both places. The label styles are shared in `theme.css`. Names and values are escaped, and a `javascript:` address never becomes a link. A deleted record, or one from another workspace, has no side panel.

### Meetings

`ListMeetingsForDay` gained `upcoming()`, `recent()` and `find()`, and Home's meeting details use `find()` too. A meeting synced from several mailboxes has a row per mailbox, so `oneCopyEach()` keeps one, the member's own copy first. Only meetings the member may see are listed or opened.

### List pages

The page marks its buttons with `data-` hooks: `data-page-label`, `data-view-id`, `data-view-favorite`, `data-create-view`, `data-view-settings-create`, `data-mass-send`, `data-add-column` and `data-add-column-item`. `readPage()` reads them each time the window opens, so a switched view or a new selection is right without a reload. A row shows when its button exists, and choosing the row clicks that button.

### Favorite views

- A favorite view is a `favorites` row with `record_type = 'saved_view'`. The table's check constraint and unique index already allowed it, so there is no migration
- `DeleteSavedView` deletes the view and its favorites in one transaction
- `CanonicalRecordUrl::savedView()` owns the link to a view. Rela's links use it too, so a link to a Notes table view opens the table
- The window, the sidebar and the page tell each other about a change through `refresh-favorites` and `favorites-updated`
- A list switches its view without a page load, so it sends `view-opened` and the sidebar marks the right row. The sidebar also refreshes after Rela writes, because Rela can rename a view

### Copy and help pages

- The window's text is in `lang/{en,de,es,fr,it}/filament/command-menu.php`. The phone Search page's hints in `panel.php` changed too
- Four help pages are updated in all five languages: finding anything, asking Rela about your data, taking notes and working with tasks
- `bin/help-screenshots.mjs` takes the help page's picture of the window

## Speed

Timed locally with a draft of the query, in one workspace with 101,000 companies, 50,000 people, 60,000 tasks, 40,000 notes and 460,000 attribute values. All five searches together took about 350 ms, and note bodies about 200 ms of that.

## Tests

| File | Covers |
|---|---|
| `tests/Feature/CRM/SearchRecordsQueryTest.php` | What matches, the order, other workspaces, permissions |
| `tests/Feature/Mcp/SearchFetchToolsTest.php` | The MCP search on the shared query |
| `tests/Feature/Filament/CommandMenuTest.php` | Rows, commands by role, side panels |
| `tests/Feature/Filament/CommandMenuFormsTest.php` | Create forms, linked records, meeting details |
| `tests/Feature/Filament/CommandMenuMeetingsTest.php` | Which meetings are listed, and their side panel |
| `tests/Feature/Filament/PhoneShellTest.php` | The phone Search page |
| `tests/Feature/Favorites/FavoriteViewsTest.php` | Favorite views and the sidebar |
| `tests/Browser/Panel/CommandMenuTest.php` | Ways in, keys, late and failed answers, badges |
| `tests/Browser/Panel/CommandMenuStepsTest.php` | Second steps, record actions, copying, favorites |
| `tests/Browser/Panel/CommandMenuListPageTest.php` | Quick actions on list pages |

After editing `resources/js/filament/*`, run `php artisan filament:assets` and commit both copies.

## Known limits

- After the browser's Back button, a favorite can show its old state until a reload
- Choosing Add to favorites for a view deleted in another tab shows a general error. Nothing is saved
- Rela's search is covered by tests and was not tried in a live chat
- A screen reader and a real phone were not tried
- A saved view named like a heading, such as "Create", merges into that group. Its rows still work
