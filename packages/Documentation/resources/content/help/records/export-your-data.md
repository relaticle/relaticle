---
title: Export your records to CSV or Excel
description: Export companies, people, opportunities, tasks or notes from their list. The file follows your filters and arrives as CSV and Excel in your inbox.
order: 5
updated: "2026-12-04"
related: [help/import/update-existing-records, help/import/prepare-your-csv, help/records/restore-deleted-records]
---

An export downloads the records of one list as a CSV file and an Excel file, with the columns you choose and only the records your filters show. Open the list, click **Import / Export** and the export named for that list, such as **Export companies**, then click **Export** and download the file from your inbox when it is ready.

:::who
{{ fact:roles.can.data.export }}
:::

::::steps
1. Open the list in the sidebar: **Companies**, **People**, **Opportunities**, **Tasks** or **Notes**. Add a **Filter** first if you want only some records.
2. Click **Import / Export**, then **Export companies** (or **Export people**, **Export opportunities**, **Export tasks**, **Export notes**).
3. Under **Columns**, switch off any column you don't want, or rename its header. **Deselect all** switches every column off.
4. Click **Export**. A notice says how many rows the export will hold.
5. When it finishes, the inbox button beside the search box holds **Export completed** with two links. Click **Download .csv** or **Download .xlsx**.
::::

To export only some records, tick their rows in the list (on **Opportunities** pick **All opportunities** in the view switcher first, and on **Notes** pick **All notes**) and click **Export companies** (or the export for that list) in the bar that appears at the bottom.

## What the file holds

An export starts with each record's **ID** unless you switch that column off. Keep it when the file is the starting point for [updating records by import](/help/import/update-existing-records). Then come its built-in fields, who created it and how (**Creation Source**), when it was created and last updated, and a column for every custom attribute. Dates and times are in your own time zone, which the header names, as in "Created At (Europe/Berlin)".

| Record type | Also holds |
|---|---|
| Companies | Account owner, number of people, number of opportunities |
| People | Company, deleted date |
| Opportunities | Company, **Point of Contact**, number of notes and tasks |
| Tasks | Title |
| Notes | Title, deleted date |

On the **Pipeline** board and the tasks board, the export holds every record the filters match, including those in hidden columns and those with no stage or status.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Who can download | Only the person who ran the export, while they are still a member of its workspace |
| One list per export | Each export holds one record type. Export each list to get all of them |
| Deleted records | Included only when the list's **Deleted records** filter includes them |
| Activity | The change history is not part of any export |
| Back to Relaticle | An export is not a backup that restores itself. Bring records back with an [import](/help/import/update-existing-records) |
