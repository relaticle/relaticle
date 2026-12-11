---
title: Attribute types you can add
description: Add text, number, currency, email, phone, link, date, choice, yes or no, color and record link attributes. The type can't be changed after saving.
order: 1
updated: "2026-12-11"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/control-where-a-field-appears, help/custom-attributes/edit-the-options-in-a-select-field]
---

You can add text, number, currency, email, phone, link, date, choice, yes or no, color and record link attributes. The **Type** you pick decides how values are entered, shown, filtered and sorted, and it can't be changed after you save the attribute.

## Text and numbers

| Type | Use it for |
|---|---|
| Text | A short one-line value, such as a region or a VAT number |
| Long text | A few lines of plain text |
| Rich editor | Formatted text with headings and lists |
| Number | A plain number, such as headcount or a score |
| Currency | An amount in one currency. **Currency Settings** set the **Currency**, the **Display** as symbol or code, and the **Decimal Places** |

## Email, phone and web

| Type | Use it for |
|---|---|
| Email | Email addresses, checked for a valid format |
| Phone number | Phone numbers |
| Link | Web addresses, such as a website or a LinkedIn profile |

## Dates

| Type | Use it for |
|---|---|
| Date | A day, such as a renewal date |
| Date and time | A day and a time, such as a demo call |

## Choices

Each of these except Tags needs at least one option before **Create** saves it. [Edit the options in a select attribute](/help/custom-attributes/edit-the-options-in-a-select-field) covers changing them later.

| Type | Use it for |
|---|---|
| Select | One choice from a list, such as a tier or an industry |
| Status | One choice from a list, such as the stage of a renewal. Each option can have a **Category**: Not started, Started, Completed or Cancelled |
| Multi-select | Several choices from a list |
| Radio | One choice, with every option visible at once |
| Toggle buttons | One choice, shown as a row of buttons |
| Checkbox list | Several ticks from a fixed list |
| Tags | Tags typed freely, with the options you add offered as suggestions |

## Yes or no, color and links to records

| Type | Use it for |
|---|---|
| Checkbox | A single tick |
| Toggle | An on and off switch, such as an ICP flag on companies |
| Color picker | A color value |
| Record | A one-way link to another record. **Related record type** sets which record type it points to |
| Relationship | A link both records can show. **How many records** sets how many records each side holds. Fill in **Name on** for the related record type, such as **Name on companies**, to show the link there too |

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Changing the type | Not possible once the attribute is saved. Add a new attribute with the right type instead |
| Domain | Only the built-in **Domains** on companies has this type. You can't add one |
| Several values per record | Only Email, Phone number, Link and Record offer **Allow multiple values** |
| Filtering | Long text, Rich editor and Color picker attributes can't be filtered, and neither can an older encrypted attribute |
| Sorting | Email, Phone number, Link, Multi-select, Checkbox list, Tags and Record attributes can't be sorted, nor can **Domains** or anything that can't be filtered |
| File uploads | No type stores files |
