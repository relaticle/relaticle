---
title: Ask Rela about your CRM data
description: Ask Rela in plain words about your companies, people, opportunities, tasks and notes, and get answers that link every record they name.
order: 1
updated: "2026-12-28"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/getting-started/find-anything-with-search-and-filters]
---

Rela, the built-in AI assistant, answers plain-language questions about your companies, people, opportunities, tasks and notes, and links every record it names. Type into **Ask anything...** on the Home page or click **Ask Rela** in the top bar, with up to 5,000 characters and one file of up to {{ fact:chat.max_attachment_size }} per message.

::::steps
1. Open **Home** and type into **Ask anything...**, or click **Ask Rela** in the top bar to open the chat over the page you are on.
2. Ask your question in plain words, such as which opportunities close this month.
3. To share a file, click **Attach a CSV, TXT or MD file**.
4. Send the message. Rela answers in the chat and links each record it mentions.
::::

![The message box on Home with a question about the opportunities that close this month, ready to send, above the attach button, the model picker on Auto and the send button](/help-assets/ai-assistant/ask-questions-about-your-data-1.png)

Type **@** to mention a record. Companies, people, opportunities, tasks and notes come up as you type, and Rela reads the one you pick.

## What Rela can answer

- **Finding records.** It searches the way you can and links each record it mentions.
- **Summaries.** A digest of a company and everything attached to it, or an overview of the workspace.
- **Pipeline numbers.** Counts and totals by stage or by company, straight from your opportunities.
- **Members.** Who is in the workspace, so you can assign work.
- **Files.** A CSV's rows become proposed records, {{ fact:chat.attachment_rows }} per reply. For the rest of a people or companies file, Rela links the import wizard.

When you open the chat from a record's page, a chip above the message box names that record and Rela takes it as context. Dismiss the chip to leave the record out.

## Manage your conversations

Every chat is saved and gets a title from its first exchange. In the sidebar's **Chats** group, a row's menu offers **Rename chat** and **Delete chat**, and **All chats** opens a searchable list. Click **New chat** or press `n` to start another.

Under each answer you can copy it, regenerate it, or rate it with a thumbs up or down. Hover a message you sent and click **Edit message** to change it: the conversation continues from there.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Message length | 5,000 characters |
| Files | One CSV, TXT or MD file per message, up to {{ fact:chat.max_attachment_size }} |
| Text in a TXT or MD file | Rela reads the first {{ fact:chat.text_file_limit }} of each file. One chat holds up to {{ fact:chat.conversation_text_limit }} of attached text, then you start a new chat to attach more |
| Rows proposed from a CSV | {{ fact:chat.attachment_rows }} per reply, with a link to the import wizard for the rest of a people or companies file |
| Reply time | A reply stops after {{ fact:chat.reply_timeout }} seconds and says so. Ask for a shorter answer or for it in parts. Changes it already proposed stay on their card |
| Sending speed | The workspace shares a per-minute limit. Past it, the chat shows **Sending too fast** with a countdown and sends your message itself |
| Changes | Every create, update or delete waits for your approval, as [Approve changes Rela proposes](/help/ai-assistant/approve-what-the-assistant-changes) explains |
| Exports | Rela can't export records to a file. It links the page that can |
