---
title: Work with people records
description: A person record keeps the emails, phone, job title and company of someone you work with, and its page gathers their tasks, notes and changes.
order: 2
updated: "2026-12-25"
related: [help/records/company-records, help/getting-started/add-your-first-person]
---

A person record holds someone you work with: up to {{ fact:records.max_emails }} email addresses by default, a phone number, job title, LinkedIn and the company they belong to. Click **People** in the sidebar and click a name to open the person's page, where **Edit** changes their details and the tabs hold their tasks, notes and history.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Click **People** in the sidebar. The list shows each person's company, emails and job title.
2. Click a name to open the person's page, or click **Open preview** beside it to read it in a side panel.
3. To change them, click **Edit**, change **Name**, **Company**, **Emails**, **Phone Number**, **Job Title**, **LinkedIn** or your own attributes, and click **Save changes**.
4. If their company isn't in Relaticle yet, click **Create company** beside **Company**, fill in the company and save it. It is then picked in **Company**, ready to save with the person.
::::

You can also add a person from a company's **People** tab, which links them to that company, or many at once [by import](/help/import/what-each-record-type-needs).

## The fields

| Field | What it holds |
|---|---|
| **Name** | The person's name. The only required field |
| **Company** | The one company they belong to. It links to the company's page |
| **Emails** | Their email addresses. Import matches existing people on them |
| **Phone Number** | One number, with a country picker |
| **Job Title** | Their role |
| **LinkedIn** | Their LinkedIn profile |

Every custom attribute your workspace adds for people appears here too.

## The record page

The page has the same header as a company: **Edit**, the **Actions** button (three dots) with **Copy page URL**, **Copy record ID** and **Delete record**, and icon buttons that add a linked note or task. When your plan includes [sequences](/help/sequences/enroll-people-in-a-sequence), **Enroll in sequence** is there too. Its tabs are **Overview**, **Activity**, **Tasks** and **Notes**, plus **Emails** and **Meetings** when email and calendar sync is on. A person has no **People** tab; open their company for colleagues.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Name | Required |
| Emails | Up to {{ fact:records.max_emails }} per person unless **Maximum values** on the attribute is changed. Each address belongs to one person: one that another person has is refused with "already assigned to another record" |
| Deleting **Emails** | **Emails** is a **System** attribute: you can edit it under **Custom attributes** but not delete it. **Phone Number**, **Job Title** and **LinkedIn** can be deactivated |
| Company | One company per person |
| Phone Number | One number per person |
