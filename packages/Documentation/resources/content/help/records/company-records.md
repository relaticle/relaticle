---
title: Work with company records
description: A company record holds one business, its account owner and domains, and its page gathers the people, tasks, notes and changes linked to it.
order: 1
updated: "2026-12-25"
related: [help/records/people-records, help/getting-started/create-your-first-company, help/records/see-who-changed-a-record]
---

A company record holds one business you sell to or work with: its account owner, up to {{ fact:records.max_domains }} domains by default, its LinkedIn, and every person, task and note linked to it. To change its details, open it from **Companies** in the sidebar and click **Edit**.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Click **Companies** in the sidebar. **All companies** lists every company, newest first.
2. Click a company's name to open its page, or click **Open preview** beside the name to read it in a side panel without leaving the list.
3. To change it, click **Edit**, change **Name**, **Account Owner**, **ICP**, **Domains**, **LinkedIn** or your own attributes, and click **Save changes**.
4. To add a person who works there, open the **People** tab and click **New person**. The person is linked to this company.
::::

![A company page with Details on the left and the Overview, Activity, People, Tasks, Notes, Emails and Meetings tabs on the right](/help-assets/records/company-records-1.png)

## The fields

| Field | What it holds |
|---|---|
| **Name** | The company's name. The only required field |
| **Account Owner** | The member responsible for the company. **New company** sets it to you |
| **ICP** | A switch for "fits our ideal customer profile", handy as a list filter |
| **Domains** | The company's web domains. Import matches existing companies on them |
| **LinkedIn** | The company's LinkedIn page |

Every custom attribute your workspace adds for companies appears here too.

## The record page

The left side shows **Details**, **Record info** (who created the company and when) and, with email and calendar sync on, **Communication Intelligence**. Above them sit **Edit** and the **Actions** button (three dots) with **Copy page URL**, **Copy record ID** and **Delete record**. Below the name, two icon buttons add a linked note or task, and **Compose email** sits beside them when email is on. When your plan includes [sequences](/help/sequences/enroll-people-in-a-sequence), **Enroll in sequence** is there too.

| Tab | What it shows |
|---|---|
| **Overview** | The page opens here: highlights, the next due task, and the latest activity, notes, tasks and emails, with **View all** for each |
| **Activity** | Changes to the company, newest first, for the last {{ fact:activity.retention_days }} days. See [See who changed a record](/help/records/see-who-changed-a-record) |
| **People** | The people at this company, with **New person** and **Search** |
| **Tasks**, **Notes** | Tasks and notes linked here, with **New task** or **New note**, **Attach** for one that already exists, and **Search** |
| **Emails**, **Meetings** | Emails and meetings linked to the company, when email and calendar sync is on |

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Name | Required |
| Domains | Up to {{ fact:records.max_domains }} per company unless **Maximum values** on the attribute is changed. Each domain belongs to one company: one that another company has is refused with "already assigned to another record" |
| Deleting **Domains** | **Domains** is a **System** attribute: you can edit it under **Custom attributes** but not delete it. **ICP** and **LinkedIn** can be deactivated |
| Account Owner | One member per company |
| Opportunities | The company page has no opportunities tab. Filter **Opportunities** by **Company** to list them |
| Logo | Fetched from the company's domain on installs with a logo source set up. There is no upload |
| Deleting a company | Its people, opportunities, tasks and notes stay. See [Restore a deleted record](/help/records/restore-deleted-records) |
