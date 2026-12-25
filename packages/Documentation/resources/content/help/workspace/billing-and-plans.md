---
title: Billing and plans
description: Relaticle Cloud charges each workspace one plan price, whatever its number of members. The owner subscribes on Billing, during or after the trial.
order: 3
updated: "2026-12-25"
feature: Billing
related: [help/ai-assistant/ai-credits-and-limits, help/workspace/rename-or-delete-your-workspace]
---

Relaticle Cloud charges each workspace one plan price, whatever its number of members. Your first workspace starts with a {{ fact:trial.days }}-day Cloud Pro trial that needs no card.

:::who
{{ fact:roles.can.billing.manage }}
:::

::::steps
1. Click your workspace name at the top of the sidebar, then **Billing**.
2. Under **Choose your plan**, pick **Yearly** or **Monthly**.
3. Click **Subscribe now** on Cloud Pro or Cloud Scale, then complete the Stripe checkout page.
::::

Other members don't see **Billing** in the menu or in **Workspace Settings**. A link to it, such as the one shown when AI credits run out, shows them the plan and the credits and names the owner who manages billing.

## What each plan costs

{{ fact:plans.table }}

Every plan has unlimited members and records. Enterprise is agreed with us: click **Talk to us** on the Billing page.

## The trial

The trial runs Cloud Pro with {{ fact:trial.credits }} AI credits and up to {{ fact:trial.mailboxes }} connected mailbox. Trial credits don't refill. [Sequences](/help/sequences), premium AI models, the plan's monthly credits and credit packs unlock with your first subscription payment. If you subscribe during the trial, your card is not charged until the trial ends, so the trial limits apply until then.

Each owner gets one trial and one budget of {{ fact:trial.credits }} AI credits, shared by every workspace they own. The budget covers a trial and any subscription not charged yet. A workspace you create after using it starts its own trial only while you pay for another workspace. Otherwise it opens on the plan choice, because Relaticle Cloud has no free plan.

When a trial ends without a subscription, the workspace pauses. The owner can click **Request trial extension** once, on the paused page, for {{ fact:trial.extension_days }} more days. AI credits don't refill during the extension.

We keep a paused trial workspace for {{ fact:trial.keep_days }} days after the last sign-in. If no one signs in or chooses a plan in that time, we delete it and its records. We email the owner twice first. The days count from the end of the trial when no one has signed in since, and a workspace that bought AI credits is never deleted this way.

## Change or cancel the plan

**Manage subscription** on the Billing page opens the billing portal. There you update the payment method, download invoices, change the plan or cancel. A cancelled plan stays active until the end of the paid period, and the Billing page offers **Keep** with the plan's name until then.

On a plan billed by Relaticle, such as Enterprise, plan changes go through us. **Manage subscription** is where you pay its invoices.

## When a subscription lapses

The workspace pauses: the app, the REST API, the MCP server and Rela, the built-in AI assistant, stop, and email and calendar sync pause too. Your records stay stored. The owner reopens the workspace with all of them by clicking **Choose a plan** on the paused page and subscribing.

## AI credits

The plan's credits refill every month on the date the subscription started, on yearly plans too. **Buy more credits** on the Billing page adds a one-time credit pack. Purchased credits are spent after the monthly ones and carry over every refill. What a message or an AI text in a sequence costs is in [Check your AI credits and limits](/help/ai-assistant/ai-credits-and-limits).

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Who pays | Only the workspace owner subscribes, extends a trial, buys credits or opens the billing portal |
| Trial | {{ fact:trial.days }} days, one per owner, or on a later workspace while you pay for another, plus one {{ fact:trial.extension_days }}-day extension after it ends |
| Free plan | None. Self-hosted installs are free instead, as [Self-hosting](/developers/self-hosting) explains |
| Paused trial workspace | Deleted after {{ fact:trial.keep_days }} days with no sign-in, unless it bought AI credits |
| Deleting a workspace | Cancels its subscription at the end of the paid period. Cancelling the deletion doesn't restart it: choose **Keep** while the paid period runs, or subscribe again after |
| Plan billed by Relaticle | The workspace can't be deleted until we end the plan |
