---
title: Columns each record type can import
description: Each import needs a Name or Title column. Other columns fill attributes or link rows to companies, people, opportunities and members.
order: 2
updated: "2026-12-04"
related: [help/import/prepare-your-csv, help/import/update-existing-records, help/import/fix-import-errors]
---

Every import needs one mapped column: **Name** for companies, people and opportunities, and **Title** for tasks and notes. Every other mapped column fills an attribute, links the row to another record through **Match by**, or names the record to update as **Record ID**.

| Record type | Required column | Updates a record found by |
|---|---|---|
| Companies | Name | Record ID, domain |
| People | Name | Record ID, email, phone |
| Opportunities | Name | Record ID |
| Tasks | Title | Record ID |
| Notes | Title | Never: every row adds a note |

## Link a column to existing records

| Record type | Links you can map |
|---|---|
| Companies | **Account Owner** |
| People | **Company** |
| Opportunities | **Company**, **Point of Contact** |
| Tasks | **Companies**, **People**, **Opportunities**, **Assignee** |
| Notes | **Companies**, **People**, **Opportunities** |

A custom attribute of the Record type is a link too, and maps the same way.

A link column maps itself with **Record ID** selected, which only works when the column holds IDs from an export. Pick the field your file holds instead:

::::steps
1. On **Map**, open the attribute beside the link column, such as **Company**.
2. Point at the link in the list to open **Match by**.
3. Pick the field your column holds: **Record ID**, **Domain**, **Email**, **Phone** or **Name**.
::::

| Match by | Works for | When no record matches |
|---|---|---|
| **Record ID** | Every link | The value is flagged on **Review** and not linked |
| **Domain** | Companies | A company with that domain is added and linked |
| **Email**, **Phone** | People | A person with that email or phone is added and linked |
| **Email** | Account Owner, Assignee | The value is flagged. Only workspace members can be owners and assignees |
| **Name** | Companies, people | A new record is added, even when one with that name exists. Rows of one file that name it share it |

## Example files

These files imported as shown, each with its links set to **Domain** or **Email**. Their column names come from a workspace with English attribute names.

```
Name,Domain,LinkedIn,Account Owner
Ramp,ramp.com,https://www.linkedin.com/company/ramp,pro@relaticle.test
Loom,loom.com,https://www.linkedin.com/company/loom,pro@relaticle.test
```

```
Name,Email,Phone,Job Title,Company
Karim Atiyeh,karim@ramp.com,+1 212 555 0101,CTO,ramp.com
Joe Thomas,joe@loom.com,+1 415 555 0102,CEO,loom.com
```

```
Name,Company,Point of Contact,Amount,Stage,Close Date
Ramp Expense Sync,ramp.com,karim@ramp.com,24000,Qualification,2027-02-15
```

```
Title,Assignee,Company,Due Date,Priority,Status
Send Ramp the security questionnaire,pro@relaticle.test,ramp.com,2027-01-10 09:00:00,High,To do
```

```
Title,Company,Person
Notes from the Ramp discovery call,ramp.com,karim@ramp.com
```

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Record types | {{ fact:import.record_types }}, one per file |
| Owners and assignees | Workspace members only, by email or Record ID. An address that belongs to no member is flagged |
| Opportunity links | Tasks and notes link opportunities by Record ID only |
| Notes | Always added as new notes, even with an `ID` column |
| Linked records it adds | A company added through **Domain** or a person added through **Email** or **Phone** is named after that value and holds nothing else. Import companies and people first to avoid it |
