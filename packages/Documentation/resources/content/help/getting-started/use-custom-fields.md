---
title: Use custom attributes
description: A custom attribute adds a value Relaticle has no built-in place for, such as a lead source. Add one under Workspace Settings, Custom attributes.
order: 5
updated: "2026-12-06"
related: [help/custom-fields/add-and-manage-fields, help/custom-fields/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
---

A custom attribute adds a value Relaticle has no built-in place for, such as a lead source, and it appears on that record type's forms as soon as you save it. Open **Workspace Settings**, **Custom attributes**, pick the record type, click **Add attribute**, choose a **Type**, enter a **Name** and click **Create**.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Click your workspace name at the top of the sidebar, then **Workspace Settings**, then the **Custom attributes** tab.
2. Pick the record type on the left: **Companies**, **People**, **Opportunities**, **Tasks** or **Notes**.
3. Click **Add attribute**.
4. Choose a **Type**, such as Text, Number, Currency, Date, Select or Link, and type a **Name**.
5. For Select and the other choice types, click **Add option** once for each choice and name it.
6. Click **Create**.
::::

![The Custom attributes tab for opportunities, listing Amount, Close Date and Stage marked System, and a Lead Source attribute of type Select](/help-assets/getting-started/use-custom-fields-1.png)

The attribute shows up right away on that record type's forms, record pages and lists.

![The Create Opportunity form with the new Lead Source attribute right below Stage](/help-assets/getting-started/use-custom-fields-2.png)

## Settings

An attribute offers only the settings its type supports: **Color the options** on Select, Multi-select and Tags, **Allow multiple values** on Email, Phone number, Link and Record, and **Unique per record type** on most text, number and contact types. No setting hides an attribute. Each list's **View settings** choose its columns. [Control where an attribute appears](/help/custom-fields/control-where-a-field-appears) explains both.

## System attributes

A **System** badge marks **Emails** on people, **Domains** on companies, **Amount**, **Close Date** and **Stage** on opportunities, **Status** and **Priority** on tasks, and **Body** on notes. Their row menu offers only **Edit**, where you can change their settings and the options of a select such as **Stage**. You can't rename, deactivate or delete them.

Every other attribute also offers **Deactivate**, and you can rename it. That includes ones that ship with Relaticle, such as **Job Title**, **Phone Number** and **LinkedIn** on people and **ICP** on companies.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Names | Up to {{ fact:attributes.max_name_length }} characters, unique within a record type. A name already in use, in any letter case, is refused |
| Choice types | Need at least one option before **Create** saves them |
| Filtering | Every attribute can be filtered except Long text, Rich editor and Color picker attributes, older encrypted ones and deactivated ones |
| Removing | Deactivate an attribute first. **Delete** appears only once it is deactivated, and it removes every stored value. See [Add, edit, deactivate and delete attributes](/help/custom-fields/add-and-manage-fields) |
| Types | [Attribute types you can add](/help/custom-fields/field-types-you-can-add) lists them all |
