---
title: Control where an attribute appears
description: Visible in List offers an attribute as a list column, and Visible in View shows it on the record page. Toggleable Hidden keeps the column out until added.
order: 3
updated: "2026-12-05"
related: [help/custom-fields/add-and-manage-fields, help/custom-fields/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
---

**Visible in List** makes an attribute available as a column in its record type's list, and **Visible in View** shows it on the record page. Both start on, and **Edit** in the attribute's row menu under **Workspace Settings**, **Custom attributes** changes them for the whole workspace.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Click your workspace name at the top of the sidebar, then **Workspace Settings**, then the **Custom attributes** tab.
2. Pick the record type on the left.
3. Choose **Edit** in the attribute's row menu.
4. Switch the settings under **Settings**, then click **Submit**.
::::

![The Settings switches of a text attribute in the Edit attribute form: Visible in List, Visible in View, Toggleable Hidden, Encrypted and Unique Per Entity Type](/help-assets/custom-fields/control-where-a-field-appears-1.png)

An attribute with both visibility settings off still appears on the create and edit forms. Use that for values you record but rarely read.

## What each setting does

| Setting | Offered for | What it does |
|---|---|---|
| Visible in List | Every type | Makes the attribute available as a list column. It shows unless **Toggleable Hidden** is on or a view hides it |
| Visible in View | Every type | Shows the attribute on the record page and in the record details that Rela, the built-in AI assistant, shows |
| Toggleable Hidden | Attributes with **Visible in List** on | Keeps the column out of the list until someone adds it from **View settings**, **Add attribute to view** |
| Unique Per Entity Type | Text, Textarea, Number, Email, Phone Number, Link | Refuses a value another record of the type already holds, with a message such as `The value "DE811569869" is already assigned to another record.` |
| Encrypted | Text, Phone Number, Select | Stores the values encrypted. Set it when you add the attribute, because the switch is locked after saving |
| Allow Multiple Values | Email, Phone Number, Link, Record | Lets one record hold several values. On Email, Phone Number and Link, **Maximum Values** sets how many |
| Enable Color Options | Select, Tags Input | Gives each option a color, shown on its badges, and on board columns for a Select |

The **Offered for** column lists the types you can add. The built-in **Domains** on companies also has **Allow Multiple Values**, and **Unique Per Entity Type** on and locked, so no two companies share a domain.

## Filters and sorting

Filtering and sorting need no setting. A list can be filtered by any attribute except Textarea, Rich Editor and Color Picker attributes, encrypted ones and archived ones. It can be sorted by the same attributes, except Email, Phone Number, Link, Multi Select, Checkbox List, Tags Input and Record attributes and **Domains**. [Find anything with search and filters](/help/getting-started/find-anything-with-search-and-filters) shows how.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Scope | Settings apply to everyone in the workspace. A view's **View settings** can still add or hide a list column |
| **Encrypted** | Can't be turned on or off after the attribute is saved. Encrypted attributes can't be filtered or sorted |
| Hiding from forms | Not possible. Every active attribute appears on the create and edit forms. Deactivate it to take it off |
