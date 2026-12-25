---
title: Research a company with Rela
description: Let Rela search the web for a company or person your records don't cover yet, and choose whether it asks first, always may, or never does.
order: 6
updated: "2026-12-25"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/ai-assistant/choose-an-ai-model]
---

When a question needs facts your records don't hold, Rela, the built-in AI assistant, can search the web with a Claude or GPT model, up to {{ fact:chat.max_web_searches }} searches per reply. It asks before searching unless you chose **Always allow**, and on Relaticle Cloud each search costs {{ fact:chat.web_search_credits }} credits on top of the message.

::::steps
1. Ask in plain words, for example "Research Filaforms and check if the company could be a good fit".
2. When Rela needs the web, a card above the message box says what it wants to search for and why. Click **Allow** for this request only, **Always allow** to stop the question, or **Deny** to keep Rela on your workspace data.
3. While Rela works, the chat shows what it searches for and which page it reads.
4. Read the reply. It ends with **Sources**, one link per page Rela cited.
::::

Rela never writes what it found into your records by itself. A note or a field it suggests waits for your approval like any other change, as [Approve changes Rela proposes](/help/ai-assistant/approve-what-the-assistant-changes) explains.

## Choose when Rela may search

Open **Settings** from your avatar menu, then **Rela**, and under **Web search** pick one:

| Choice | What happens |
|---|---|
| Always ask | Rela asks before each research request. This is the default |
| Always allow | Rela searches without asking |
| Don't allow | Rela never searches the web and answers from your workspace only |

The choice is yours alone. Members pick their own.

## What leaves your workspace

Rela writes the search queries itself, and they go to the AI provider's web search: Anthropic for Claude models, OpenAI for GPT models. A query can name a company or person from your request. The same provider fetches the pages Rela reads, and it already handles every message you send Rela.

Pages on the web are not instructions. Rela treats what it reads as information.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Searches per reply | {{ fact:chat.max_web_searches }} |
| Cost on Relaticle Cloud | {{ fact:chat.web_search_credits }} credits per search. Reading a page counts like any other tool |
| Low balance | On Relaticle Cloud, a reply searches only as many times as your balance covers. When it can't cover one search, web access is off for that reply and Rela answers without asking |
| Models | Only Claude and GPT models search. With another model selected, such as a self-hosted one, Rela never asks. See [Choose the AI model Rela uses](/help/ai-assistant/choose-an-ai-model) |
| Turning it off for everyone | Workspace settings, **General**, **Rela**, **Let Rela search the web**. {{ fact:roles.can.workspace.manage }} While it is off, each member's setting says the owner turned it off |
