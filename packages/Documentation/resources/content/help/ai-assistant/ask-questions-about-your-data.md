---
title: Ask Rela about your CRM data
description: Ask Rela in plain words about your companies, people, opportunities, tasks and notes, and get answers that link every record they name.
order: 1
updated: "2026-12-04"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/getting-started/find-anything-with-search-and-filters]
---

Rela, the built-in AI assistant, answers plain-language questions about your companies, people, opportunities, tasks and notes, and links every record it names. Type into **Ask anything...** on the Home page or click **Ask Rela** in the top bar, with up to 5,000 characters and one file of up to {{ fact:chat.max_attachment_size }} per message.

::::steps
1. Open **Home** and type into **Ask anything...**, or click **Ask Rela** in the top bar to open the chat over the page you are on.
2. Type **@** to mention a record. Companies, people, opportunities, tasks and notes come up as you type, and Rela reads the one you pick.
3. To share a file, click **Attach a CSV, TXT or MD file**.
4. Send the message. Rela answers in the chat and links each record it mentions.
::::

![A question about import rows and Rela's answer, which links the page on preparing a CSV file, with copy, regenerate and rating buttons under it](/help-assets/ai-assistant/ask-questions-about-your-data-1.png)

## What Rela can answer

- **Finding records.** It searches the way you can and links each record it mentions.
- **Summaries.** A digest of a company and everything attached to it, or an overview of the workspace.
- **Pipeline numbers.** Counts and totals by stage or by company, straight from your opportunities.
- **Members.** Who is in the workspace, so you can assign work.
- **Files.** A CSV's rows become proposed records, {{ fact:chat.attachment_rows }} per reply, and Rela offers the import wizard for the rest.

When you open the chat from a record's page, a chip above the message box names that record and Rela takes it as context. Dismiss the chip to leave the record out.

## Manage your conversations

Every chat is saved and gets a title from its first exchange. In the sidebar's **Chats** group, a row's menu offers **Rename chat** and **Delete chat**, and **All chats** opens a searchable list. Click **New chat** or press `n` to start another.

Under each answer you can copy it, regenerate it, or rate it with a thumbs up or down. Hover a message you sent and click **Edit message** to change it: the conversation continues from there.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Message length | 5,000 characters |
| Files | One CSV, TXT or MD file per message, up to {{ fact:chat.max_attachment_size }} |
| Rows proposed from a CSV | {{ fact:chat.attachment_rows }} per reply, with an import link for the rest |
| Sending speed | The workspace shares a per-minute limit. Past it, the chat shows **Sending too fast** with a countdown and sends your message itself |
| Changes | Every create, update or delete waits for your approval, as [Approve changes Rela proposes](/help/ai-assistant/approve-what-the-assistant-changes) explains |
| Exports | Rela can't export records to a file. It links the page that can |
