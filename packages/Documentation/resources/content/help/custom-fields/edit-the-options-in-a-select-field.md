---
title: Edit the options in a select attribute
description: Rename, reorder, add, or colour the choices in any select, including pipeline stages and task statuses.
order: 4
updated: "2026-12-06"
related: [help/custom-fields/add-and-manage-fields, help/getting-started/track-a-deal-through-the-pipeline, help/tasks-and-notes/use-the-task-board]
---

The choices inside every select-style attribute are yours to edit, and that
includes the two selects Relaticle ships with strong opinions about: the
opportunity **Stage** attribute (your pipeline) and the task **Status** attribute
(your board columns).

1. Click your workspace name at the top of the sidebar, then **Custom
   Attributes** (workspace owners and Admins only).
2. Pick the record type's tab: **Opportunities** for stages, **Tasks** for
   statuses.
3. Open the attribute and edit its **Options**: rename any option in place,
   **Add Option** for new ones, drag to reorder, or remove ones you don't
   use.

![The Stage attribute's options editor, each pipeline stage with its own colour swatch, name box, drag handle, and remove button](/help-assets/custom-fields/edit-the-options-in-a-select-field-1.png)

The change lands everywhere at once: forms, list filters, and the boards,
whose columns start from the options and their order. Each member's own order
and hidden columns apply on top. Renaming "Prospecting" to "New lead" relabels
the board column. Adding a "Contract sent" option adds a column.

## What happens to existing records

- **Renaming** an option keeps every record pointing at it. Records show the
  new name immediately.
- **Removing** an option clears it from records that used it; they'll show an
  empty value until someone picks a new one. Check the board column is empty
  before removing a stage.

## Colours

If the attribute has **Color the options** on (Stage does by default), each
option gets a colour swatch, used for the badges in lists and on board
cards. Set colours in the same Options editor, from the same palette the
board offers.
