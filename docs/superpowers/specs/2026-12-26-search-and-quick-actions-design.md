# Search window and quick actions: design

Issue: #1503. Branch: `feat/search-and-quick-actions`. Status: approved 2026-12-26.

## Why

⌘K focuses the sidebar field, which matches only names and titles. An email, a domain or a phone number finds nothing, and no command can be run from the keyboard. Rela's search tool already matches those details, so the product answers the same question in two ways.

## Goals

- Find a record by any detail a person would type
- Reach common commands from the keyboard on any page of the app panel
- One search behind the window, the phone Search page, Rela and the MCP server

## Not in this project

- A larger note editor with templates and meeting links. It gets its own design
- Merging records, until #885 ships
- Actions for rows selected in a list
- Relationship strength marks, call recording and an app directory
- A new database index, and any wait for the index branch
- A separate package. Reuse outside Relaticle is discussed after this ships

## What a member sees

One window with two ways in.

| Way in | Opens with | Finds |
|---|---|---|
| `/` | Records: recently opened first, then recently changed | Records |
| ⌘K, Ctrl K, or the sidebar field | Meetings, quick actions, help | Quick actions, help and records |

```
+----------------------------------------------------+
| google                               Ask Rela  Tab |
+---------------------------+------------------------+
| Results                   | Google   (Owner)       |
| > Google  google.com  Co. | Description            |
|   Create "google"         | google.com             |
+---------------------------+------------------------+
| Up/Down Navigate         Actions ⌘K  Open record ↵ |
+----------------------------------------------------+
```

### Search

- Matches names, titles, emails, domains, phone numbers in any format, record IDs and text attributes, note bodies and task descriptions included
- Never matches an attribute that is switched off, option IDs, rich text markup or the IDs of linked records
- Order: exact name or ID, then names that start with the text, then names that contain it, then other matches. Ties go to the record changed last
- Shows up to 20 records of the open workspace that the member may view
- A row shows avatar, name, email or domain, type, and a mark when it is a favorite
- The last row, Create "google", asks for the type, then opens that type's create form with the name filled in. Nothing is saved until the member saves the form. Quick actions offer the same row when no record matches, below any matching command

### Side panel

- A record shows its name, owner and filled attributes. Encrypted attributes stay out
- A meeting shows its time, the member's reply and its guests
- A command shows no side panel

### Quick actions

- **Meetings:** up to 3 upcoming and 3 recent. Enter opens the existing meeting details, which hold the reply buttons. "View upcoming meetings" goes to Home. The group needs a connected mailbox and the email feature
- **This record:** first on a company, person or opportunity page: create task, create note, write email, copy link, add to or remove from favorites
- **Create:** task, note, company, person, opportunity
- **Go to:** Home, each record list, Emails, settings
- **Other:** search records, ask Rela, write email, invite teammates
- **Help:** the support entries the user menu already lists, plus the help center

A command the member may not use is not listed.

### Actions on a highlighted record

⌘K inside the window opens a menu: open, open in a new tab, copy domain or email, create task, create note. A task or a note offers only the first two.

### Create note

`N`, or "Create note", opens a second step in the same window: choose a company, person or opportunity, or "Create without a record". The existing note form then opens with that record linked. On a record page the step is skipped and that record is linked.

### Keys

| Key | Does |
|---|---|
| `/` | Search |
| ⌘K | Quick actions. With a record highlighted, its actions |
| `T` / `N` | Create task / create note |
| Up, Down, Enter | Move and run |
| ⌘Enter | Open the record in a new tab |
| Tab | Open a new chat with the typed text in the message box. The member sends it |
| Escape | Close the menu, then the step, then the window |

`/`, `T` and `N` do nothing while a member types in a field or a dialog is open. `N` no longer starts a chat. `C` still writes an email and ⌘J still opens Rela.

### Phones

The Search page keeps its design and gets the new results. It keeps one section per record type, with up to 10 records each, so a common word cannot let companies hide every note. Email templates leave its results, because they are not CRM records. The window is a desktop and tablet surface.

## Approaches

| | Trade-off |
|---|---|
| Restyle Filament's search | Least code for search, but commands, recents and steps fight its design |
| **Our own window (chosen)** | Fits every part above. We own the keyboard handling and accessibility |
| Load records into the browser | Instant typing, but slow to load, stale, and cannot cover every attribute |

## How it is built

- `App\Queries\Crm\SearchRecordsQuery` owns the search. The window, `App\Filament\Pages\Search`, Rela's `SearchCrmTool` and the MCP `SearchTool` call it. The two tools each held a copy of the matching code, and the copies had drifted: Rela matched switched-off attributes and MCP did not. Both keep their reply shape, and MCP keeps its snippets. Best match first replaces MCP's alphabetical order. The search text is cut at 255 characters, the limit MCP publishes
- `App\Livewire\App\CommandMenu` is mounted once at the end of the page body. It returns rows and side panels without rendering itself again, and it hosts the create forms so they open over any page
- `resources/js/filament/command-menu.js` holds the window's state. Commands filter in the browser. Records come from the server 200 ms after the last key. A late answer to an older search is dropped
- `ListMeetingsForDay` gains upcoming, recent and find-one reads. Home's meeting lookup moves there
- Filament's own search is switched off in the app panel. The sidebar field becomes a button
- Create forms are the existing resource forms, so permissions, defaults and notifications stay the same
- Copy goes into all five languages, and the help page on search is updated in all five

## Speed

Measured locally in one workspace with 101,000 companies, 50,000 people, 60,000 tasks, 40,000 notes and 460,000 attribute values. All five searches together took about 350 ms with a draft of the query. Note bodies took about 200 ms of that. The final query is measured again before the pull request. Above 600 ms, the pull request says so and names the index that would help.

## Errors and accessibility

- A failed search says so and offers to try again. It never shows "No results"
- The window is a labelled dialog that keeps focus inside and returns it on close. The list is a listbox and the highlighted row is announced

## How we know it works

- **Feature tests:** each kind of match, the order, no records from another workspace, commands hidden by role, a note linked to the chosen record
- **Browser tests:** both ways in, the keys, the note step, focus on close, no shortcut while typing
- **By eye:** light and dark, at 1440 and 768 pixels, plus the phone Search page at 393

## Already written on the branch, not committed

`SearchRecordsQuery`, the change to `SearchCrmTool` (its 12 tests pass), the meeting reads, and an unfinished `CommandMenu` that does not run yet. Each is kept, changed or dropped to match the approved design.
