---
title: Check your AI credits and limits
description: Each message to Rela costs at least 1 credit from your workspace's monthly allowance on Relaticle Cloud. See what each plan includes and how to top up.
order: 4
updated: "2026-12-25"
feature: Billing
related: [help/ai-assistant/choose-an-ai-model, help/workspace/billing-and-plans]
---

On Relaticle Cloud, each message to Rela, the built-in AI assistant, costs at least 1 credit from your workspace's monthly allowance, and more on a pricier model or when Rela uses tools to answer. Your balance is under workspace settings, **Billing**, **AI credits**, and the allowance resets each month on the day your subscription started.

:::who
Every member can see the balance. Only the workspace owner can buy credits.
:::

::::steps
1. Click your workspace name in the sidebar to open workspace settings, then open **Billing**.
2. Read **AI credits**: the credits available, how many of the monthly allowance are used, and the reset date.
3. To top up, click **Buy more credits**.
::::

## What each plan includes

{{ fact:credits.table }}

Credits belong to the whole workspace, not to each person. Paid workspaces can buy credit packs. Bought credits are spent only after the monthly allowance and never expire. What each plan costs is in [Billing and plans](/help/workspace/billing-and-plans).

## What a message costs

A reply costs the model's credit multiplier plus half a credit for each tool Rela uses, such as searching records or drafting a proposal, rounded up. The multipliers are in [Choose the AI model Rela uses](/help/ai-assistant/choose-an-ai-model). Each web search adds {{ fact:chat.web_search_credits }} credits, as [Research a company with Rela](/help/ai-assistant/research-a-company-with-rela) explains. The final cost settles after the answer completes.

## What an AI text in a sequence costs

An email in a sequence can hold [texts that AI writes](/help/sequences/create-a-sequence#let-ai-write-a-part-of-the-email). Each text uses 1 credit for each person, when the step is due. For example, 2 texts in an email to 50 people use 100 credits. A text that AI could not write uses none.

## When credits run out

The chat shows **You've used all your AI credits** with your reset date, and new messages wait until then. Paid workspaces get an **Add credits** button on the same notice. A sequence step with an AI text is held, and nothing is sent. Once there are credits again, the owner of the run clicks **Check again**. The rest of the CRM keeps working.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Cheapest reply | 1 credit |
| Reset | Monthly on the day your subscription started, yearly plans included. A trial's allowance lasts the whole trial |
| Messages per minute | Shared by the workspace, per plan, as the table above shows. Past it, the chat shows **Sending too fast** and sends your message itself |
| Connected assistants | Claude, ChatGPT and other clients of the MCP server spend no credits themselves. An AI text in a sequence uses 1 credit, even when an assistant enrolled the person |
| Self-hosted installs | No credit limit. Rela runs on your own provider key or local model, and only a per-minute limit applies, set as the [Self-Hosting Guide](/developers/self-hosting) describes |
