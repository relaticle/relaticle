---
title: Ask the assistant about your data
description: Chat with your CRM in plain language. Search records, summarise your pipeline, and pull quick answers.
order: 1
updated: "2026-10-05"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/getting-started/find-anything-with-search-and-filters]
---

The assistant reads your workspace's companies, people, opportunities, tasks,
and notes, so you can ask questions instead of clicking through lists:
"which deals close this month?", "summarise everything we know about Acme",
"what's the total pipeline value by stage?".

There are three ways to start:

- The **Home** page is a chat. Type into **Ask anything...** and send.
- Click **Ask Rela** in the top bar to open the chat panel over whatever
  page you're on.
- Pick any past conversation from **Chats** in the sidebar, or press `n`
  for a new one.

![A chat conversation answering "which deals are closing this month" with a deal list and a pipeline-value-by-stage table](/help-assets/ai-assistant/ask-questions-about-your-data-1.png)

## Point it at specific records

Type **@** in the message box to mention a record. People, companies,
opportunities, tasks, and notes all come up as you type. A mentioned record is
passed to the assistant directly, so "what's the status of @Q1 Enterprise
Deal?" needs no further explanation.

When you open the chat panel from a record's page, the assistant already knows
which record you're looking at. A small context chip above the message box
shows it, and you can dismiss the chip if you don't want that context.

## What it can answer

- **Finding things**: it searches records the same way you can, and links
  each record it mentions.
- **Summaries**: a digest of a company and everything attached to it, or a
  workspace-wide overview.
- **Pipeline maths**: counts and totals grouped by stage or company, straight
  from your opportunity data.
- **Your team**: who's in the workspace, for assigning work.

You can attach a CSV, TXT or MD file of up to {{ fact:chat.max_attachment_size }} to a message. Rela
proposes the records in it, up to 25 at a time. For a bigger CSV of people
or companies, it links the import wizard with your columns already mapped.

For anything it can't do in chat, such as exporting records to a file, it
links you to the right page instead of guessing.

## Manage your conversations

Every chat is saved. In the sidebar's **Chats** group you can rename or delete
a conversation from its row; **All chats** opens a searchable list of every
conversation. Titles are generated automatically from the first exchange.

Each answer has controls underneath: copy it, regenerate it, or rate it with
a thumbs up or down so the team knows how the assistant is doing. You can also
edit a message you already sent, and the conversation replays from that point.

## Rate limits

The per-minute message limit is shared across the workspace. If your team
sends faster, the chat shows **Sending too fast** with a countdown and
sends your message automatically when the window opens, so nothing is lost.
A single message can be up to 5,000 characters.
