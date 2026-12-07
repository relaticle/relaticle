---
title: Import your existing data
description: Import a CSV of companies, people, opportunities, tasks or notes. Map its columns and review every value before any record is saved.
order: 4
updated: "2026-12-04"
related: [help/import/prepare-your-csv, help/import/update-existing-records, help/import/fix-import-errors]
---

An import adds records from a CSV file: {{ fact:import.record_types }}, up to {{ fact:import.max_rows }} rows and {{ fact:import.max_file_size }} per file. Open the list, click **Import / Export** and the import named for that list, then map the columns and review every value before any record is saved.

:::who
{{ fact:roles.can.data.import }}
:::

::::steps
1. Open the list you are importing into: **Companies**, **People**, **Opportunities**, **Tasks** or **Notes**.
2. Click **Import / Export**, then **Import companies**. The label names the list you are on.
3. Drop your file on the upload area or click **Choose a .CSV file**, then click **Continue**.
4. On **Map**, check the **Map to** field beside each column. Columns with matching names map themselves. Pick another attribute to change one, or click its **×** to leave the column out. Click **Continue**.
5. On **Review**, open each column. Its values sit under **All**, **Needs Review**, **Modified** and **Skipped**. Correct a value inline or skip it, then click **Continue**.
6. Check how many records will be created and updated, click **Start Import**, then **Start import** to confirm.
::::

![The Map step, with the file's Name, Domain and LinkedIn columns mapped to the Name, Domains and LinkedIn attributes, and a preview of the values Ramp and Retool](/help-assets/getting-started/import-your-existing-data-1.png)

When it finishes, **Import Complete** shows how many records were created, updated and failed.

![Import Complete with 2 created, 0 updated and 0 failed, beside a Continue with Rela button](/help-assets/getting-started/import-your-existing-data-2.png)

Every import stays listed under **Workspace Settings**, **Import History**, with its counts.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| File | One CSV file, up to {{ fact:import.max_rows }} rows and {{ fact:import.max_file_size }} |
| Record types | {{ fact:import.record_types }}, one record type per file |
| Existing records | An import can update records you already have instead of adding copies. See [Update existing records with an import](/help/import/update-existing-records) |
| Values the wizard flags | [Fix import errors](/help/import/fix-import-errors) lists each one and its fix |
| Column format | [Prepare your CSV file](/help/import/prepare-your-csv) covers headers, dates and lists |
