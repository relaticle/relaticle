---
title: Work with opportunity records
description: An opportunity record holds a sale in progress, its amount, close date and stage, linked to a company and a person, on the board or in a list.
order: 3
updated: "2026-12-25"
related: [help/getting-started/track-a-deal-through-the-pipeline, help/custom-attributes/edit-the-options-in-a-select-field, help/records/company-records]
---

An opportunity record holds a sale in progress: its amount, its close date, its stage, the company it is with and the person you work with there. **Opportunities** in the sidebar opens the **Pipeline** board, where each opportunity is a card in its stage's column and **Open preview** on the card shows the whole record.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Click **Opportunities** in the sidebar. The page opens on **Pipeline**, the board.
2. Hover a card and click **Open preview** to read the opportunity in a side panel. **Open record** there opens its full page.
3. To change it, click the card, change **Name**, **Company**, **Point of Contact** or any other field, and click **Submit**. On the opportunity's page, **Edit** opens the same fields with **Save changes**.
4. To move it to another stage from the board, drag the card into that column, or click the card's **Actions** button and choose **Move to**.
5. After **Move to**, pick the new stage. The card moves to that column.
::::

## The fields

| Field | What it holds |
|---|---|
| **Name** | What the sale is. The only required field |
| **Company** | The company the sale is with |
| **Point of Contact** | The person you work with at the company |
| **Amount** | What the sale is worth. Cards show it by default |
| **Close Date** | When it should close. Cards read "Closes Today", "Closes Tomorrow" or the date with "(Overdue)" |
| **Stage** | Where it is in your pipeline. Its options are your stages |

Every custom attribute your workspace adds for opportunities appears here too.

## The board and the list

Open the view switcher (**Pipeline**) and pick **All opportunities** for a sortable table instead. On the board, **Filter** narrows every column and **Sort** orders the cards inside each column. Without a sort, cards keep the order you dragged them into.

**View settings** shapes the board. **Grouped by** builds the columns from another single-choice attribute. **Visible columns** hides a column, and **Show No Stage** adds one for opportunities with no stage. **Lanes** splits the board into a lane per company. **Visible attributes** chooses what each card shows, and **Add attribute to view** adds more. **Show attribute labels** and **Hide empty attributes** change how a card reads.

The buttons at the end of the filter row switch between **Collapsed columns** and **Expanded columns**, and between **Compact cards** and **Full cards**. Each column has **Add opportunity**, which creates one in that stage. The board keeps your settings, filters and sort for you alone. Choose **Create new view** in the view switcher to save the board as a view.

A stage's header menu can rename, recolor, hide, collapse or delete the stage, and switch on **Confetti** for cards moved into it. Changing the stages needs the right to manage custom attributes. {{ fact:roles.can.fields.manage }}

## The record page

The page opens on **Overview**, which shows the stage on a track of every stage, then **Amount**, **Close Date**, **Company**, **Point of Contact** and the next due task, and the latest activity, notes, tasks and emails. **Activity**, **Tasks** and **Notes** tabs follow, plus **Emails** and **Meetings** when email and calendar sync is on. The header has **Edit** and the **Actions** button (three dots) with **Copy page URL**, **Copy record ID** and **Delete record**.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Name | Required |
| Stage | One stage per opportunity |
| Company and Point of Contact | One of each |
| Deleting the built-in attributes | **Amount**, **Close Date** and **Stage** are **System** attributes: you can edit them under **Custom attributes** but not delete them |
| Amount | One currency, set on the **Amount** attribute, for every opportunity |
