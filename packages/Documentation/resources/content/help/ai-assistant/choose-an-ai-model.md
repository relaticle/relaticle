---
title: Choose the AI model Rela uses
description: Pick the model behind Rela from the message box, or leave it on Auto. On Relaticle Cloud, the model's credit multiplier scales what a message costs.
order: 3
updated: "2026-12-04"
related: [help/ai-assistant/ai-credits-and-limits, help/ai-assistant/ask-questions-about-your-data, help/ai-assistant/research-a-company-with-rela]
---

Click **Select AI model** in the message box and pick a model, or leave it on **Auto**, which uses the first model your workspace can use and moves to the next one if a provider fails. On Relaticle Cloud, each model's credit multiplier scales what a message costs, and models marked **Pro** need the Pro plan or above.

::::steps
1. Open the chat with Rela, the built-in AI assistant, on **Home** or with **Ask Rela**.
2. Click **Select AI model** beside the send button. It shows the current choice, **Auto** by default.
3. Pick a model from the list. A check marks the one in use.
::::

![The model picker open above the message box, listing Auto, Sonnet 5.5, Sonnet 5, GPT 5.5 and Opus 5.5, then three self-hosted models](/help-assets/ai-assistant/choose-an-ai-model-1.png)

## Models and what they cost

{{ fact:chat.models }}

The multiplier scales what a message costs in credits, as [Check your AI credits and limits](/help/ai-assistant/ai-credits-and-limits) explains. Auto costs whatever the model it picked costs.

A model your plan doesn't include shows a **Pro** badge, and clicking it shows **Available on the Pro plan.** with an **Upgrade** link. During the trial, and on a plan not charged yet, the badge reads **Locked**. Clicking it shows **Premium models unlock after your first subscription payment.** with a **View billing** link.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Who the choice applies to | Only you. Members pick their own, and the full chat remembers yours in the browser you chose it in |
| Self-hosted models | An install can add Ollama or any OpenAI-compatible endpoint. Its models appear at the end of the same list |
| Web search | Only Claude and GPT models can search the web. See [Research a company with Rela](/help/ai-assistant/research-a-company-with-rela) |
| A failed provider | Auto moves to the next model. A model you picked yourself shows the error instead |
