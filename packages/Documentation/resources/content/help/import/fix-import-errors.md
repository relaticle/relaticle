---
title: Fix import errors
description: What each refused upload and flagged value means, how to correct or skip it on Review, and how to download the rows that failed.
order: 4
updated: "2026-12-27"
related: [help/import/prepare-your-csv, help/import/what-each-record-type-needs, help/import/update-existing-records]
---

Correct or skip each value the import flags on **Review** before you click **Start Import**, because a value still flagged is not imported. Rows that fail during the import come back as a CSV under **Download Failed Rows**, so you can fix them and import only those rows.

:::who
{{ fact:roles.can.data.import }}
:::

## The upload is refused

The message appears under the upload area.

| Message | Fix |
|---|---|
| Maximum {{ fact:import.max_rows }} rows allowed. | Split the file into parts of up to {{ fact:import.max_rows }} rows and import each |
| Row 2 is not UTF-8 text. In Excel, choose File > Save As > CSV UTF-8, then upload the file again. | Save the file as CSV UTF-8, as the message says, and upload it again |
| The first row is read as column names, and this file has no rows below it. Add one record per row, then upload the file again. | Write the column names in the first row and one record per row below them |
| CSV file is empty | The file has no column names. Export it again from its source |
| Duplicate column names found. | Rename one of the columns that share a name |

A file over {{ fact:import.max_file_size }} is refused when it uploads. Split it the same way.

## Map won't continue

| What you see | Fix |
|---|---|
| **Required: Name** (or **Title**) and a disabled **Continue** | Map a column to Name, or Title for tasks and notes |
| **Avoid creating duplicate records** | Click **Go Back** and map a matching column, or **Continue without mapping** to add every row as new. See [Update existing records with an import](/help/import/update-existing-records) |
| A column did not map | Open its **Map to** list and pick the attribute |

## Values flagged on Review

A flagged value has a warning sign, and its column has a dot in the list on the left. Open the column and its **Needs Review** tab, then point at the warning sign to read the message.

::::steps
1. Type over the value, or pick an option for a select attribute. The fix applies to every row that holds that value and moves it to **Modified**.
2. Or click **Skip this value** to import those rows without it. It moves to **Skipped**.
3. Click **Continue** when **Needs Review** shows 0 in every column.
::::

| Message | Fix |
|---|---|
| The Emails field must be a valid email address. | Correct the address, or skip it |
| Invalid number format. Expected: Point | Remove letters and currency signs. If the file writes `24,50`, set **Decimal separator** to **Comma** |
| Invalid choice. Must be one of: ... | Pick one of the options listed, or add the option to the attribute first and upload again |
| Invalid date format. Expected: ISO standard | Set **Date format** to **European** (day first) or **American** (month first). Then correct any date still flagged |
| This attribute holds at most 5 values. | The cell has more values than the attribute's **Maximum values**. Skip it, or remove the extra values in the file, or raise the maximum under **Custom attributes**, and upload again |
| No Company found matching 'ramp.com' by Record ID | The column holds domains, not IDs. Go **Back** to **Map** and pick **Domain** under **Match by** |
| The value must be true or false (accepted: true, false, 1, 0, yes, no). | Write `true`, `false`, `yes`, `no`, `1` or `0` |

A date such as `03/04/2027` reads as 3 April under **European** and 4 March under **American**, so set the format before you correct anything. Dates written as `YYYY-MM-DD` read one way only.

## Rows that fail during the import

**Import Complete** counts failed rows, and **Download Failed Rows** gives them back as a CSV with your columns and an **Import Error** column. The same file stays under **Workspace Settings**, **Import History**, **Failed Rows**. Fix those rows and import only them. The rows that succeeded are already saved.

| Import Error | Fix |
|---|---|
| Name is required and was empty. | Fill in the name. A blank required cell is not flagged on **Review** |
| A date that is not valid for the selected format | Write the date as `YYYY-MM-DD`, set **Date format** to **ISO standard** for that column, and import the row again |
| A value already held by another record | Emails and domains belong to one record each. Remove the value or match that record instead |

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Undo | None. Import a few rows first and check them |
| Flagged values left as they are | Not imported, with no error. A new record leaves the attribute empty, an update keeps the stored value, and a flagged Name or Title fails a new row |
| Corrected dates | A date corrected on **Review** imports under any **Date format** |
| File | Up to {{ fact:import.max_rows }} rows and {{ fact:import.max_file_size }}. See [Prepare your CSV file](/help/import/prepare-your-csv) |
| History | **Import History** lists every run with its total, created, updated, skipped and failed counts |
