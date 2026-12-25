---
title: Export your records to CSV or Excel
description: Export companies, people, opportunities, tasks or notes from their list. The file follows your filters and arrives as CSV and Excel in your inbox.
order: 5
updated: "2026-12-25"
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

The people in a follow-up sequence have their own export. See [See the results of a sequence](/help/sequences/see-the-results-of-a-sequence#export-the-list).

## What the file holds

An export holds the columns below, in this order, then one column for each custom attribute. Keep **ID** when the file is the starting point for [updating records by import](/help/import/update-existing-records). Dates and times are in your own time zone, which the header names, as in "Created At (Europe/Berlin)".

| Record type | Columns |
|---|---|
| Companies | ID, Company Name, Workspace, Account Owner, Created By, Number of People, Number of Opportunities, Created At, Updated At, Creation Source |
| People | ID, Workspace, Creator, Creation Source, Company, Name, Created At, Updated At, Deleted At |
| Opportunities | ID, Opportunity Name, Company, Point of Contact, Workspace, Created By, Number of Notes, Number of Tasks, Created At, Updated At, Creation Source |
| Tasks | ID, Workspace, Creator, Creation source, Title, Created At, Updated At |
| Notes | ID, Workspace, Creator, Creation source, Title, Created At, Updated At, Deleted At |

On the **Pipeline** board and the tasks board, the export holds every record the filters match, including those in hidden columns and those with no stage or status.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Who can download | Only the person who ran the export, while they are still a member of its workspace |
| One list per export | Each export holds one record type. Export each list to get all of them |
| Deleted records | Included only when the list's **Deleted records** filter includes them |
| Activity | The change history is not part of any export |
| Back to Relaticle | An export is not a backup that restores itself. Bring records back with an [import](/help/import/update-existing-records) |
