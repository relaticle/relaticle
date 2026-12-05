---
title: Capture leads from a web form
description: Relaticle has no form builder. Maxforms connects to Relaticle Cloud and turns each submission into linked records you switch on per form.
order: 5
updated: "2026-12-04"
related: [help/import/update-existing-records, docs/rest-api/overview, help/ai-assistant/connect-claude-or-chatgpt]
---

Maxforms, a form builder, connects to Relaticle Cloud and turns each form submission into linked records you switch on per form: a company, a person, an opportunity, a note and a task. Connect it from the form's **Integrate** tab in Maxforms, then approve it once in Relaticle with **Authorize**.

:::who
{{ fact:roles.can.records.create }} Maxforms writes as the person who connected it.
:::

::::steps
1. In Maxforms, open the form's **Integrate** tab, find the **Relaticle** card and click **Connect**.
2. Click **Connect New Account** and sign in to Relaticle if asked.
3. On the Relaticle screen, pick the workspace under **Which workspace?** if you belong to more than one, then click **Authorize**.
4. Back in Maxforms, under **What each submission creates**, switch on the records you want, such as **Create Company**, and map each Relaticle attribute to a form answer. Your custom attributes are listed beside the built-in ones.
5. Save, send a test submission, and open the new records in Relaticle.
::::

## What a submission creates

| Record | What it usually holds |
|---|---|
| Company | The submitter's organization |
| Person | The submitter, linked to the company |
| Opportunity | What the form opens, linked to the company and the person |
| Note | The answers, attached to the records above |
| Task | A follow-up, attached the same way |

A form that needs only a person and a note creates only those two.

## Avoid duplicate people and companies

Maxforms can find a person or company you already have instead of adding a second one. People match on **Emails** and companies on **Domains**, because no two records share an email or a domain.

In the form's Relaticle settings in Maxforms, map the form's email answer to **Emails**, then pick **Emails** under **Match existing people by**. Do the same with **Domains** for companies. A repeat submitter then updates their person and company, and the opportunity, note and task are added new each time.

## See or revoke the connection

Open **Access Tokens** from your avatar menu. Maxforms is listed under **AI Connectors** with the workspace it writes to. **Revoke** ends its access at once for every form you connected, and new submissions fail to arrive until you connect again.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Form builder | Relaticle has no form builder of its own. The form lives in [Maxforms](https://maxforms.com/integrations/relaticle) |
| Relaticle Cloud only | Maxforms cannot connect to a self-hosted install. A self-hosted install can take form data through the [REST API](/developers/rest-api#upsert-a-person-or-company), whose upsert endpoints update a person or company by a unique attribute |
| Permissions | Maxforms asks to read your records and to create and update them. It cannot delete anything |
| One workspace | Each connection writes to the one workspace chosen on **Authorize** |
| Paused workspaces | A paused workspace cannot be chosen. Submissions to a workspace that pauses later fail until it is subscribed again |
| Updates | Only people and companies are updated. Opportunities, notes and tasks are added new with every submission |
