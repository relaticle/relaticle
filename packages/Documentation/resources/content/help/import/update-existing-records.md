---
title: Update existing records with an import
description: An import updates a record instead of adding a copy when a row matches it by Record ID, email, phone or domain. Notes are always added new.
order: 3
updated: "2026-12-04"
related: [help/import/what-each-record-type-needs, help/import/fix-import-errors, help/records/export-your-data]
---

An import updates a record instead of adding a copy when a row matches it: people by Record ID, email or phone, companies by Record ID or domain, and opportunities and tasks by Record ID. Before **Start Import**, the summary shows how many records will be created and how many will be updated.

:::who
{{ fact:roles.can.data.import }}
:::

::::steps
1. Put a matching column in the file: an `ID` column from an export, or the people's emails or the companies' domains.
2. Upload the file. On **Map**, check that the column maps to **Record ID**, **Emails**, **Phone Number** or **Domains**.
3. On **Review**, correct or skip the values the import flags, then click **Continue**.
4. Read the summary. "1 will be updated" means a row found its record. Click **Start Import**, then **Start import**.
::::

When several matching columns are mapped, the import uses only the first of Record ID, email, domain and phone, for every row. A file with no matching column for its record type opens **Avoid creating duplicate records** when you click **Continue** on **Map**. Click **Go Back** to map one, or **Continue without mapping** to add every row as new.

## What an update changes

| In the file | What happens to the record |
|---|---|
| A value in a mapped column | Replaces the stored value |
| An empty cell in a mapped column | Clears that attribute. Name, Title and links keep their value |
| A column you did not map, or a value you skipped on **Review** | Leaves the stored value as it is |
| New emails, domains or multi-select options | Joins the ones the record already has |
| Records named in a column that links several | Join the records it already links. A column that links one record replaces it |
| Two rows that match the same record | The later row updates what the earlier row wrote |
| A Record ID that matches no record | Skips the row. **Import History** counts it under **Skipped** |

## Update from an export

The surest match is the Record ID, because no two records share one.

1. Export the list, as in [Export your records to CSV or Excel](/help/records/export-your-data). The file has an `ID` column.
2. Change the values, delete the rows you are not changing, and keep `ID` as it is.
3. Import the file. `ID` maps to **Record ID** on its own.

```
ID,Name,Email,Job Title
01m912vg8j39v9w3t9sx8ff1t3,Karim Atiyeh,karim.atiyeh@ramp.com,
```

This row added `karim.atiyeh@ramp.com` beside Karim's first email and cleared his Job Title. When any row in the file has an `ID`, a row with an empty `ID` is skipped. Import new records in a separate file.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Opportunities and tasks | Match by Record ID only |
| Notes | Never updated. Every row adds a note, even with an `ID` column |
| Deleted records | Not found. A row whose Record ID belongs to a deleted record is skipped. A row whose email, phone or domain belongs to one adds a new record |
| Undo | None. Import a few rows first and check them |
| Emails and domains on other records | Each email and domain belongs to one record. A row that matches one record by ID but carries an email or domain another record holds fails, and is listed under **Download Failed Rows** |
