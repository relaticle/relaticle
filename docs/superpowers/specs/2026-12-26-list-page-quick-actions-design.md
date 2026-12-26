# Quick actions on list pages

Follows the [search window and quick actions](2026-12-26-search-and-quick-actions-design.md) (#1503). It builds on that branch.

## Why

⌘K offers record actions on a record page. On a list page it offers nothing about the list, so a member must reach for the mouse to save a view, add a column or email the selected rows.

## What a member sees

On a list, board or cards page, two groups follow the meetings:

```
Enterprise accounts                     the open view
  Add to favorites
  Ask Rela                       ⌘ J
  Send email        3 selected
Companies                               the page
  Create view
  Add column
```

| Row | Shows when | Does |
|---|---|---|
| Add to favorites, Remove from favorites | The open view is one the member saved | Adds or removes the view in the sidebar's Favorites |
| Ask Rela | Always. It moves here from Other | Opens the Rela panel beside the list |
| Send email | Rows are selected and the page can email them | Opens the email composer for the selected rows |
| Create view | The page can save its current state | Opens the "Create view" form |
| Add column | The table offers its Add column menu | Asks for the attribute inside the window, then shows it as a column |

- Add column lists the attributes the table hides, narrows them as the member types, and keeps "Create attribute" at the end. That row opens the existing form. The back arrow and Escape return to the quick actions
- The groups read the page each time the window opens, so a switched view or a new selection is right without a reload
- Typing filters these rows like every other command
- A favorite view sits in the sidebar with the records, moves into folders, and opens the view. Renaming the view renames it there. Deleting the view removes it
- A phone has no window, so nothing changes there. Its Records page lists favorite views too

## Not included

- Rela knowing which view and filters are open. That changes its prompt and needs an evaluation run, so it is a project of its own
- A favorite for the built-in views such as All companies. The sidebar already links to each list
- A switch to add several columns in a row
- Replying to a meeting from the side panel
- New single-letter shortcuts

## Approaches

1. **The window presses the page's own button (chosen).** Create view, Add column and Send email exist as buttons that already check the member's permission. A row shows when its button is on the page. No rule is copied
2. **The window runs the actions itself.** It would need the page's filters, columns and selection sent across, and a second copy of each permission check
3. **The server lists the rows for the page's address.** Switching a view or selecting a row does not change the address, so the rows would be wrong until a reload

## Decided

- Only saved views can be favorites
- Ask Rela opens the panel and passes nothing about the list
- The work is a separate pull request on top of the first

## Builder's calls

- A favorite view is a `favorites` row with `record_type = 'saved_view'`. The table's check constraint and unique index already allow it, so there is no migration
- `CanonicalRecordUrl` owns the link to a view, and the chat links use it too
