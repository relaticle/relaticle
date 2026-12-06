---
title: Control where an attribute appears
description: Every active attribute shows on forms, record pages, lists, exports and Rela. Each list's View settings choose the columns it shows.
order: 3
updated: "2026-12-05"
related: [help/custom-fields/add-and-manage-fields, help/getting-started/find-anything-with-search-and-filters]
---

An active attribute appears everywhere its record type does. That means the
create and edit forms, the record page, the list, exports, and Rela. No setting
on the attribute hides it from one of those places. To take an attribute out of
all of them, deactivate it on the **Custom attributes** page. Its values are
kept.

## Choose the columns a list shows

Each list chooses its own columns. Until you change it, a list shows a column
for every active attribute.

1. Open the list, such as **Companies**.
2. Click **View settings** in the toolbar.
3. Drag a column to move it, or open its menu and pick **Hide from view**.
4. Pick **Add attribute to view** to bring a hidden attribute back as a column.

Your column choices are yours alone, and an open saved view keeps them. Hiding a
column changes only the list. The form and the record page still show the
attribute. See
[Find anything with search and filters](/help/getting-started/find-anything-with-search-and-filters)
for saved views.

## Filters and sorting

- **Filters** need no setting. You can filter a list by most attributes from the
  filter row above it. Textarea, Rich editor, and Color picker attributes have no
  filter, and neither does an older encrypted attribute. See
  [Find anything with search and filters](/help/getting-started/find-anything-with-search-and-filters).
- **Search** needs no setting. Rela and the MCP server match the values of
  Text, Textarea, Email, Phone number, Link, Domain, and Color picker attributes. They
  skip choice, record, Rich editor, number, date, and currency attributes. The
  sidebar search matches names and titles.
- **Sorting** works on text, number, currency, and date columns. Multi-value
  and contact-type columns (emails, phones, links) don't sort.

## Settings by type

The attribute form shows only the settings its type supports.

| Setting | Types | What it does |
|---------|-------|--------------|
| Color the options | Select, Multi-select, Tags input | Gives each option a colour, shown as badges in lists and on the board |
| Allow multiple values | Email, Phone number, Link, Domain, Record | Lets one record hold several values |
| Maximum values | Email, Phone number, Link, Domain | Caps the values one record can hold, up to 20. It appears once **Allow multiple values** is on |
| Unique per record type | Text, Textarea, Number, Email, Phone number, Link | No two records of this type can share a value. This is how Domains and Emails prevent duplicates |

On system attributes, you can't change **Unique per record type**. No attribute
can be made required, so a record always saves with its attributes left empty.

New attributes are never encrypted. An attribute that was encrypted before
stays encrypted, and it can't be filtered or sorted.
