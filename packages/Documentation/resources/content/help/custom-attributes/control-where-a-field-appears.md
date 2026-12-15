---
title: Control where an attribute appears
description: Every active attribute shows on forms, record pages, lists, exports and Rela. A list's View settings choose which of its columns show.
order: 3
updated: "2026-12-06"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
---

An active attribute shows everywhere its record type does: the create and edit forms, the record page, the list, exports and Rela, the built-in AI assistant. No setting on the attribute hides it from one of those places.

To hide a column, use the list's **View settings**. To take an attribute out of every place, **Deactivate** it under **Workspace Settings**, **Custom attributes**, which keeps its values.

## Choose the columns a list shows

::::steps
1. Open the list, such as **Companies**.
2. Click **View settings** above it.
3. Drag a column to move it, or open its menu and pick **Hide from view**.
4. Pick **Add attribute to view** to bring a hidden attribute back as a column.
::::

Until you change it, a list shows a column for every active attribute. Your column choices are yours alone, and an open saved view keeps them. Hiding a column changes only the list: the form and the record page still show the attribute.

## Settings by type

:::who
{{ fact:roles.can.fields.manage }}
:::

The attribute form under **Custom attributes** shows only the settings its type supports.

| Setting | Offered for | What it does |
|---|---|---|
| Color the options | Select, Multi-select, Tags | Gives each option a color, shown on its badges, and on board columns for a Select |
| Allow multiple values | Email, Phone number, Link, Record | Lets one record hold several values |
| Maximum values | Email, Phone number, Link | Caps the values one record holds, up to 20. It appears once **Allow multiple values** is on |
| Unique per record type | Text, Long text, Number, Email, Phone number, Link | Refuses a value another record of the type already holds, with a message such as `The value "DE811569869" is already assigned to another record.` |

The **Offered for** column lists the types you can add. The built-in **Domains** on companies also allows multiple values, and its **Unique per record type** is on and locked, so no two companies share a domain.

## Filters and sorting

Filtering and sorting need no setting. A list can be filtered by any attribute except Long text, Rich editor and Color picker attributes, older encrypted ones and deactivated ones. It can be sorted by the same attributes, except Email, Phone number, Link, Multi-select, Checkbox list, Tags and Record attributes and **Domains**. [Find anything with search and filters](/help/getting-started/find-anything-with-search-and-filters) shows how.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Scope | Column choices in **View settings** are yours alone. The attribute itself shows for everyone in the workspace |
| Hiding from one place | Not possible. Deactivate the attribute to take it off forms, record pages, lists, exports and Rela |
| Required attributes | No attribute can be made required, so a record always saves with its attributes empty |
| Encryption | New attributes are never encrypted. One encrypted before stays encrypted, and it can't be filtered or sorted |
