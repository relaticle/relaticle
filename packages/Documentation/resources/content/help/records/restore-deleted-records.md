---
title: Restore a deleted record
description: A deleted record stays in Deleted records until someone force deletes it. Filter the list to it, tick the record and click Restore selected.
order: 4
updated: "2026-12-04"
related: [help/records/company-records, help/records/export-your-data, help/records/see-who-changed-a-record]
---

A deleted company, person, opportunity, task or note keeps its values and links under **Deleted records** until someone force deletes it. Open its list, add the **Deleted records** filter set to **only**, tick the record and click **Restore selected**.

:::who
{{ fact:roles.can.records.delete }}
:::

::::steps
1. Open the record type's list in the sidebar, such as **Companies**. On **Opportunities** pick **All opportunities** in the view switcher, and on **Notes** pick **All notes**, since the board and the cards have no row boxes.
2. Click **Filter** and choose **Deleted records**, the last field in the list. Then choose **only**. The list now shows deleted records alone.
3. Tick the record, or several.
4. Click **Restore selected** in the bar at the bottom of the list, then **Restore**.
::::

The record returns to its list with its values and its links: a company's people and opportunities, and the tasks and notes on it. Its **Activity** tab keeps the history of the last {{ fact:activity.retention_days }} days. To go back to the normal list, click **Remove deleted records** on the filter chip.

## Delete a record

On a record's page, click the **Actions** button (three dots), then **Delete record** and **Delete**. In a list, tick the rows and choose **More**, **Delete selected**. Either way the record leaves lists, search and the board, and moves to **Deleted records**.

## Delete a record for good

With **only** set, tick the record, then choose **More**, **Force delete selected** and **Delete**. This removes the record permanently, and there is no way to restore it in Relaticle. {{ fact:roles.can.records.force_delete }} If there is any doubt, [export the records](/help/records/export-your-data) first.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| How long deleted records stay | Until someone force deletes them. They don't expire on their own |
| Deleting the whole workspace | Removes every record, deleted or not, {{ fact:deletion.grace_days }} days after the owner deletes the workspace |
| Domains and emails taken meanwhile | A deleted company's domains and a deleted person's emails are free for other records. If another record took one, the restore stops with "1 record wasn't restored" and names the value and who has it. Change that record first |
| Linked records | Deleting a company leaves its people, opportunities, tasks and notes in place. Restoring the company links them again |
| Force delete | Permanent. No list, filter or restore brings the record back |
| History | The workspace **Activity** log keeps who deleted and restored a record for {{ fact:activity.retention_days }} days, even after a force delete. See [See who changed a record](/help/records/see-who-changed-a-record) |
