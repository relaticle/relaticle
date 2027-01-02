---
title: Create and assign a task
description: A task holds one follow-up and can carry a status, priority, due date and assignees. Click New task on Tasks, or on the Tasks tab of a record.
order: 1
updated: "2026-12-25"
related: [help/tasks-and-notes/use-the-task-board, help/tasks-and-notes/take-notes-on-your-records, help/records/restore-deleted-records]
---

Click **New task** on **Tasks** or on a record's **Tasks** tab, enter a **Title**, pick one or more **Assignees** and click **Create**. Each member you add is notified in the app unless they switched that off or added themselves.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Click **Tasks** in the sidebar, then **New task**. On a record's page, open its **Tasks** tab and click **New task** there.
2. Enter a **Title**. It's the only required field.
3. Set **Status**, **Priority** and **Due Date** if the task needs them.
4. Under **Assignees**, pick one or more members. Under **Relations**, link the companies, people and opportunities the task is about.
5. Write the details in **Description**. Type `/` to add a heading, a list, a checklist or an image.
6. Click **Create**, or **Create & create another** to add the next one.
::::

## The fields

| Field | What it holds |
|---|---|
| **Title** | What needs doing. The only required field |
| **Status** | To do, In progress or Done to start with. These are the board's columns by default |
| **Priority** | Low, Medium or High to start with |
| **Due Date** | A date and time. It sets the overdue badge, the order on **Home** and the daily digest |
| **Assignees** | Any number of members of this workspace |
| **Relations** | The companies, people and opportunities the task is about |
| **Description** | Rich text, with checklists and images |

Every custom attribute your workspace adds for tasks appears below these.

## Edit, complete or delete a task

Click a task's title in the list to open it, change what you need and click **Save changes**. To finish it, set **Status** to **Done**, drag its card to **Done** on [the task board](/help/tasks-and-notes/use-the-task-board), or click **Mark complete** beside it on **Home**. To delete tasks, tick them in the list and choose **More**, **Delete selected**, or click **Delete** in a card's **Actions** menu on the board. A deleted task can be [restored](/help/records/restore-deleted-records).

## Find your tasks

- **Home** has a **Tasks** panel with up to {{ fact:tasks.home_max_items }} of your open tasks, the soonest due first. **View all** opens the list filtered to the tasks assigned to you.
- On **Tasks**, click **Filter**, choose **Assignees** and **is any of**, then pick a member. **Group** gathers the rows by **Status** or **Priority**.
- **Global search** in the sidebar finds a task by its title. A record's **Tasks** tab has its own **Search**.

## Notifications

Open **Settings** from your avatar menu, then **Notifications**.

- **Task Assignments** tells you when someone else adds you to a task. The **App** column is on to start with, and **Email** is off until you switch it on.
- **Daily digest** emails you at about {{ fact:tasks.digest_hour }} in your time zone, listing your open tasks that are overdue or due today. It's on to start with: switch off **Enable daily digest** to stop it. Each workspace sends its own, and only when it has something to list.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Title | Required |
| **Status** and **Priority** | System attributes: you can rename and add their options under **Custom attributes**, but not delete them or change their type |
| **Done** | A status marks a task complete because it sits in the **Completed** section of **Status**, so you can rename Done freely. **Home** and the daily digest treat tasks in **Completed** and **Cancelled** as finished. **Status** keeps at least one completed status: the board, the settings page and Rela, the built-in AI assistant, refuse to delete the last one or move it out of **Completed** |
| Tasks from a [sequence](/help/sequences/work-through-the-steps) | Marking one done logs its step. When the sequence ends or moves on without it, the task leaves your lists. It isn't deleted |
| Images in **Description** | PNG, JPEG, GIF or WebP, up to {{ fact:editor.max_image_size }} each |
| **Home** panel | Shows up to {{ fact:tasks.home_max_items }} tasks. **View all** lists the rest |
| Assignment notice | Only members newly added to a task get one, and only if **Task Assignments** is on for them. Nobody is notified as a due date approaches, except through the digest |
| Daily digest | Sent only to members who signed in during the last {{ fact:tasks.digest_active_days }} days |
| Links | A task links to companies, people and opportunities. There are no subtasks and no repeating tasks |
| List search | The **Tasks** list has no search box. Use **Global search** or **Filter** |
