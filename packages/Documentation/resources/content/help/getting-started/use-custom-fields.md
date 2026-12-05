---
title: Use custom attributes
description: A custom attribute adds a value Relaticle has no built-in place for, such as a lead source. Add one under Workspace Settings, Custom attributes.
order: 5
updated: "2026-12-04"
related: [help/custom-fields/add-and-manage-fields, help/custom-fields/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
---

A custom attribute adds a value Relaticle has no built-in place for, such as a lead source, and it appears on that record type's forms as soon as you save it. Open **Workspace Settings**, **Custom attributes**, pick the record type, click **Add attribute**, choose a **Type**, enter a **Name** and click **Submit**.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Click your workspace name at the top of the sidebar, then **Workspace Settings**, then the **Custom attributes** tab.
2. Pick the record type on the left: **opportunities**, **people**, **companies**, **notes** or **tasks**.
3. Click **Add attribute**.
4. Choose a **Type**, such as Text, Number, Currency, Date, Select or Link, and type a **Name**.
5. For Select and the other choice types, click **Add Option** once for each choice and name it.
6. Click **Submit**.
::::

![The Custom attributes tab for opportunities, listing Amount, Close Date and Stage marked System, and a Lead Source attribute of type Select](/help-assets/getting-started/use-custom-fields-1.png)

The attribute shows up right away wherever that record type is created or edited.

![The Create Opportunity form with the new Lead Source attribute right below Stage](/help-assets/getting-started/use-custom-fields-2.png)

## Settings

Each attribute has switches for **Visible in List**, **Visible in View**, **Toggleable Hidden** and **Encrypted**. A text attribute adds **Unique Per Entity Type**, and a choice attribute adds **Enable Color Options**. [Control where an attribute appears](/help/custom-fields/control-where-a-field-appears) explains each one.

## System attributes

A **System** badge marks **Emails** on people, **Domains** on companies, **Amount**, **Close Date** and **Stage** on opportunities, **Status** and **Priority** on tasks, and **Body** on notes. Their row menu offers only **Edit**, where you can change their settings and the options of a select such as **Stage**. You can't rename, deactivate or delete them.

Every other attribute also offers **Deactivate**, and you can rename it. That includes ones that ship with Relaticle, such as **Job Title**, **Phone Number** and **LinkedIn** on people and **ICP** on companies.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Names | Up to {{ fact:attributes.max_name_length }} characters, unique within a record type. A name already in use is refused with "The name has already been taken." |
| Choice types | Need at least one option before **Submit** saves them |
| Filtering | Every attribute can be filtered except Textarea, Rich Editor and Color Picker attributes, encrypted ones and deactivated ones |
| Removing | Deactivate an attribute first. **Delete** appears only once it is deactivated, and it removes every stored value. See [Add, edit, and archive attributes](/help/custom-fields/add-and-manage-fields) |
| Types | [Attribute types you can add](/help/custom-fields/field-types-you-can-add) lists them all |
