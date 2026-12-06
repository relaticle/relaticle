---
title: Add, edit, and deactivate attributes
description: Create attributes on the Custom attributes page, reorder them, retire them safely, and understand system attributes.
order: 2
updated: "2026-12-05"
related: [help/custom-fields/field-types-you-can-add, help/custom-fields/control-where-a-field-appears, help/getting-started/use-custom-fields]
---

Attributes are managed on the **Custom attributes** page: click your workspace name at
the top of the sidebar and choose **Custom attributes**. Only the workspace owner
and Admins see this page. Everyone else uses the attributes; owners and Admins
shape them.

The page shows one tab per record type (Companies, People, Opportunities,
Tasks, Notes) with a count badge, and the attributes of the selected type in a
table you can search with **Search attributes...**.

![The Custom attributes page on the Opportunities tab, showing Amount, Close Date, and Stage with System badges plus a custom Deal Source attribute](/help-assets/custom-fields/add-and-manage-fields-1.png)

## Add an attribute

1. Pick the record type's tab.
2. Click **Add attribute**.
3. Choose the **Type**. This is permanent, so check
   [Attribute types you can add](/help/custom-fields/field-types-you-can-add)
   first.
4. Name it (names must be unique per record type).
5. For choice types, add the **Options**.
6. Turn on any setting the type offers, such as **Color the options** or
   **Unique per record type**, then click **Create**.

The attribute appears on the record form and the record page immediately, for
everyone in the workspace. Every list can show it as a column, chosen in that
list's **View settings**. It's also instantly usable by Rela, exports and the
CSV import, with no extra setup. See
[Control where an attribute appears](/help/custom-fields/control-where-a-field-appears).

## Edit and reorder

Click an attribute's row to rename it, change its options, or adjust its settings,
everything except the type. Drag the handle at the start of each row to
reorder attributes; forms and record pages follow the order you set.

## Deactivate instead of deleting

**Deactivate** moves an attribute to the collapsible **Inactive** group at the
bottom of the table. It disappears from forms and lists, but every stored
value is kept. **Activate** brings the attribute and its data straight back.
This is the safe way to retire an attribute you might need again, and the way to
hide an attribute from Rela.

**Delete** is only available on an attribute that is already inactive, and it is
destructive: the attribute, its options, and **all values stored on your
records** are removed permanently. Relaticle asks you to confirm first.

## System attributes

Attributes with a **System** badge are the ones Relaticle itself relies on: a
person's Emails, a company's Domains, an opportunity's Amount, Close Date and
Stage, a task's Status and Priority, a note's Body. You can't rename, retype,
deactivate, or delete them, but you can still edit their settings, and for the
selects among them, their options:
[rename your pipeline stages](/help/custom-fields/edit-the-options-in-a-select-field)
any time.
