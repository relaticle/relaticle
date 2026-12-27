---
title: Prepare your CSV file
description: Save a UTF-8 CSV with column names in the first row and one record per row, and name each column after the attribute it fills.
order: 1
updated: "2026-12-25"
related: [help/import/what-each-record-type-needs, help/import/fix-import-errors, help/getting-started/import-your-existing-data]
---

Save the file as CSV UTF-8 with the column names in the first row and one record per row, up to {{ fact:import.max_rows }} rows and {{ fact:import.max_file_size }}. Name each column after the attribute it fills, so the import maps it for you.

::::steps
1. Keep one record type in the file. Each list has its own import.
2. Write the column names in the first row. A column named after an attribute, such as `Name`, `Domains` or `Job Title`, maps to it on its own.
3. Write each value in the format its attribute takes, from the table below.
4. Save as CSV UTF-8. In Excel, choose **File**, **Save As**, then **CSV UTF-8**.
::::

[Columns each record type can import](/help/import/what-each-record-type-needs) lists every column name.

## Value formats

| Attribute type | Write | Example |
|---|---|---|
| Text, Link | The value as it should read | `Head of Product` |
| Number, Currency | Digits with no currency symbol and no thousands separator | `24000.50` |
| Date | `YYYY-MM-DD`. Day-first or month-first dates also work once you choose **European** or **American** on **Review** | `2027-02-15` |
| Date and time | `YYYY-MM-DD HH:MM:SS`, read in your own time zone | `2027-01-10 09:00:00` |
| Email, Domains | One or more values, separated by commas | `karim@ramp.com, k@ramp.com` |
| Phone number | The number as it should read | `+1 212 555 0101` |
| Select, Radio, Toggle buttons | One option label, in any letter case | `Qualification` |
| Multi-select, Checkbox list | Option labels, separated by commas | `Referral, Event` |
| Tags | Tags separated by commas. A new tag joins the list | `enterprise, renewal` |
| Checkbox, Toggle | `true`, `false`, `yes`, `no`, `1` or `0` | `yes` |

Quote a value that holds a comma: `"Acme, Inc."`. A cell left empty leaves that attribute empty on a new record.

## Start from an export

An export of the same list makes a good template. Click **Import / Export**, then the export for that list. Its `ID` column maps to **Record ID**, which [updates those records](/help/import/update-existing-records) instead of adding copies, and each custom attribute has its own column. Link columns such as **Account Owner** hold names rather than IDs or emails, so clear them on **Map** with their **×**. Delete the rows you do not want to change, edit the rest and import the file.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| File | One CSV file, up to {{ fact:import.max_rows }} rows and {{ fact:import.max_file_size }}. Split a larger file and import each part |
| Encoding | UTF-8 only. Another encoding is refused at upload, naming the first row it cannot read |
| Column names | Only the letters a to z, digits, spaces, `-` and `_` are kept, so `Téléphone` arrives as `Tlphone` and needs mapping by hand. Two columns with one name are refused, and a column with no name becomes `Column_1`, `Column_2` and so on |
| Empty rows | Skipped, wherever they are in the file |
| Record types | One per file. You can import {{ fact:import.record_types }} |
| Dates | One format per column: ISO, European or American |
| Numbers | One decimal separator per column. With **Point**, `1.500` reads as 1.5, so choose **Comma** for a file that writes `1.500,00` |
