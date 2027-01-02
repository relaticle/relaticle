---
title: Take notes on your records
description: A note keeps meeting minutes or background in rich text, linked to companies, people and opportunities. Add one from Notes or from a record's Notes tab.
order: 3
updated: "2026-12-26"
related: [help/tasks-and-notes/work-with-tasks, help/records/company-records, help/records/restore-deleted-records]
---

To take a note on a company, person or opportunity, open its **Notes** tab and click **New note**. Enter a **Title** of up to {{ fact:notes.max_title_length }} characters, write in **Body** and click **Create** to save the note on that record.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Open the record's page and click its **Notes** tab, then **New note**. Or click **Notes** in the sidebar, then **New note**, and link the records under **Relations**.
2. Enter a **Title**.
3. Write in **Body**. Type `/` to add a heading, a list, a table or an image.
4. Click **Create**, or **Create & create another** to add the next one.
::::

## One note on several records

A note can sit on several records at once, such as a company and the two people who were in the meeting. Add them under **Relations** when you write the note, or click **Edit** later and add more.

On a company's or an opportunity's **Notes** tab, **Attach** links a note that already exists, and **Detach** in a row's **Actions** menu removes only the link. A person's **Notes** tab has no **Attach** or **Detach**, so change **Relations** on the note instead. **Delete record** is different: it removes the note from every record it sits on.

## Find a note again

- **Notes** in the sidebar opens on **Cards**, newest first and grouped as "Created today", "Created this week" and so on. **Search** there matches note titles, and **Filter** narrows the cards.
- Choose **All notes** in the view switcher for a table with **Title**, **Relations**, **Created By** and **Created At**.
- Each record's **Notes** tab lists the notes on it, with its own **Search**.
- **Search** in the sidebar finds a note by its title or its text.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Title | Required, up to {{ fact:notes.max_title_length }} characters. A longer one is refused when you save |
| **Body** | A system attribute: you can't delete it or change its type |
| Checklists | Only a task's **Description** has them. Use a bulleted list in a note |
| Images in **Body** | PNG, JPEG, GIF or WebP, up to {{ fact:editor.max_image_size }} each |
| Who sees a note | Everyone in the workspace who can see records. There are no private notes |
| Search | **Search** on **Cards** matches titles only. **Search** in the sidebar also reads the text in **Body** |
| A person's tab | No **Attach** or **Detach**. Edit the note's **Relations** instead |
| Delete | Removes the note from every record. It moves to **Deleted records**, see [Restore a deleted record](/help/records/restore-deleted-records) |
