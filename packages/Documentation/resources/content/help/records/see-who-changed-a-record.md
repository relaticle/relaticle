---
title: See who changed a record
description: The Activity tab on a company, person or opportunity lists who changed what and when. Owners and admins see every record in Workspace Settings, Activity.
order: 6
updated: "2026-12-04"
related: [help/records/company-records, help/records/restore-deleted-records, help/records/export-your-data]
---

Open the company, person or opportunity and click its **Activity** tab, which lists who created and changed it and when for the last {{ fact:activity.retention_days }} days, with each attribute's old and new value. Owners and admins can search every record at once, tasks and notes included, under **Workspace Settings**, **Activity**.

::::steps
1. Open the record from **Companies**, **People** or **Opportunities**.
2. Click the **Activity** tab, or **View all** beside **Activity** on **Overview**.
3. Find the entry, such as "Pedro Pro changed 2 attributes", and click it to see each attribute's old and new value.
::::

The tab also shows the notes and tasks added to the record. Every member's changes appear, made in the app, by import, through the API, through the MCP server or by Rela, the built-in AI assistant.

## The whole workspace at once

:::who
{{ fact:roles.can.activity.view }}
:::

Click your workspace name at the top of the sidebar, then **Workspace Settings** and **Activity**. Each row shows **When**, **Who**, **Source**, **Action**, **Type**, **Record** and **Changes**, and **View all changes** opens the full list for one save.

- **Search by record name** finds a record's rows by its name.
- **Filter** narrows the log by **Action** (Created, Updated, Deleted, Restored, Imported, Import failed), **Type**, **Who**, **Source**, and a date range with **From** and **Until**.

After a force delete the record's page is gone, but its rows stay here under the name it had, so you can still see who deleted it. Imports show as one row each, with how many records they created, updated or failed.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| How long history is kept | {{ fact:activity.retention_days }} days. Older entries are removed every day |
| Tasks and notes | No **Activity** tab of their own. Their changes appear in **Workspace Settings**, **Activity** |
| Members and viewers | See a record's **Activity** tab, but not the workspace log |
| Undo | The log shows a change but cannot reverse it. Edit the record back, or [restore it](/help/records/restore-deleted-records) if it was deleted |
| Export | The history is not part of an [export](/help/records/export-your-data) |
