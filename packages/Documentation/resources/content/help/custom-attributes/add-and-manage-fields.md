---
title: Add, edit, deactivate and delete attributes
description: Add an attribute under Workspace Settings, Custom attributes. Deactivate it to retire it with its values, then delete it from the Inactive group.
order: 2
updated: "2026-12-06"
related: [help/custom-attributes/field-types-you-can-add, help/custom-attributes/control-where-a-field-appears, help/getting-started/use-custom-attributes]
---

Add an attribute under **Workspace Settings**, **Custom attributes** with **Add attribute**, naming it in up to {{ fact:attributes.max_name_length }} characters, and change it with **Edit** in its row menu. To remove one there, **Deactivate** it first, which keeps its values, then **Delete** it from the **Inactive** group, which removes every value for good.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Click your workspace name at the top of the sidebar, then **Workspace Settings**, then the **Custom attributes** tab.
2. Pick the record type on the left, such as **Companies** or **Opportunities**.
3. Click **Add attribute**, choose a **Type** and type a **Name**.
4. For a choice type, click **Add option** once for each choice and name it.
5. Turn on any setting the type offers, such as **Color the options**, then click **Create**.
::::

![The Custom attributes tab for companies, listing Domains marked System and Unique, then LinkedIn, ICP, Customer Tier and VAT Number](/help-assets/custom-attributes/add-and-manage-fields-1.png)

The attribute appears at once on that record type's forms, record pages and lists, for everyone in the workspace. From a list or a board you can also click **View settings**, **Add attribute to view**, **Create new attribute** to add one with fewer settings.

## Edit and reorder

Choose **Edit** in a row's menu to open **Edit attribute**, then click **Save changes**. You can change the name (except on a system attribute), the settings and the options, but not the **Type**. Drag a row by its handle to reorder the attributes, and forms and record pages follow that order.

## Deactivate and delete

**Deactivate** moves an attribute to the **Inactive** group at the bottom of the table. It leaves forms, record pages, lists, filters and Rela, the built-in AI assistant, and every stored value is kept. **Activate** in the same menu brings it back with its values.

**Delete** appears only in an inactive attribute's menu. The dialog counts the records that hold a value for it. After you click **Delete attribute**, the attribute, its options and every value records held for it are gone, and nothing brings them back.

You can also ask Rela to delete an attribute, and each step waits for approval. {{ fact:roles.can.fields.manage }} Rela refuses a system attribute, and an active attribute that records still hold values for. For that one it proposes deactivating first, then the delete. An active attribute no record holds a value for, Rela can delete straight away.

## System attributes

A **System** badge marks **Emails** on people, **Domains** on companies, **Amount**, **Close Date** and **Stage** on opportunities, **Status** and **Priority** on tasks, and **Body** on notes. Their row menu offers only **Edit**, where you can change their settings and the options of a select such as **Stage**. You can't rename, deactivate or delete them.

Every other attribute also offers **Deactivate**, and you can rename it. That includes ones that ship with Relaticle, such as **Job Title**, **Phone Number** and **LinkedIn** on people and **ICP** on companies.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Names | Up to {{ fact:attributes.max_name_length }} characters. A name already used on that record type, in any letter case, is refused |
| Type | Fixed once the attribute is saved |
| Attributes per record type | {{ fact:attributes.max_per_record_type }}, counting inactive and system attributes |
| Delete | On the settings page, only from the **Inactive** group. Always permanent, with no undo |
| System attributes | Can't be renamed, retyped, deactivated or deleted |
