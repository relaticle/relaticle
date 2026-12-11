---
title: Use the task board
description: The task board shows a card per task in a column per Status to start with. Drag a card to another column, or use Move to, and its status changes.
order: 2
updated: "2026-12-11"
related: [help/tasks-and-notes/work-with-tasks, help/custom-attributes/edit-the-options-in-a-select-field, help/records/restore-deleted-records]
---

The task board starts with one column per **Status**, and dragging a card to another column changes the task's status. To open it, click **Tasks** in the sidebar and choose **Board** in the view switcher.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Click **Tasks** in the sidebar, open the view switcher, which shows **All tasks**, and choose **Board**.
2. Drag a card to another column. Or click the card's **Actions** button (three dots), then **Move to** and a status. The change saves at once.
3. To add a task in a status, click the plus button, **Add Task**, in that column. **New task** in the header starts in the first visible column.
4. To see who owns what, click **View settings**, then **Lanes**, and choose **Assignee**.
::::

![The task board with To do, In progress and Done columns, cards showing priority flags, due-date badges and assignee avatars](/help-assets/tasks-and-notes/use-the-task-board-1.png)

## Read a card

A card shows the task's title, the start of its description, its checklist progress, a flag badge for **Priority**, a **Due Date** badge and the assignees' avatars. The date badge reads "Due Today" or "Due Tomorrow", shows a later date as it is, and adds "(Overdue)" to a past one. Choose what cards show under **Visible attributes** in **View settings**.

A card's **Actions** menu has **Copy task URL**, **Copy task ID**, **Edit**, **Move to** and **Delete**. Click the card itself to edit it.

## Lanes by assignee

With **Lanes** set to **Assignee**, every member who holds a task on the board gets a row of columns, and tasks with nobody on them sit under **Unassigned**. Drag a card into another member's lane to hand it over. That member replaces the one whose lane the card left, and anyone else on the task stays on it.

## Arrange the board for yourself

Click **Filter** to narrow the board, for example to one member's **Assignees**. Click **Sort** to order the cards in every column. Without a sort, cards keep the order you dragged them into.

Drag a column header left or right to move that status. You can also reorder the statuses under **Visible columns** in **View settings**, where **Move up** and **Move down** work too. Switch a status off there to hide its column, or switch on **No Status** for tasks without one. The buttons at the end of the filter row are **Collapsed columns**, **Expanded columns**, **Compact cards** and **Full cards**.

This layout, your filters, sort and lanes are saved for you alone. Choose **Create new view** in the view switcher to keep it as a view only you see.

**Grouped by** in **View settings** can build the columns from another choice attribute instead, such as **Priority**. Dragging a card then changes that attribute. The rest of this page assumes the board is grouped by **Status**.

## Change the statuses

The columns are the options of the task **Status** attribute: To do, In progress and Done to start with. Click **Add status** at the end of the board to add one. Click a column's header to rename it, change its color, hide or collapse it, or click **Delete status**. **Confetti** in that menu fires confetti on the screen of whoever moves a card into the status, for everyone in the workspace. You can also [edit the options under Custom attributes](/help/custom-attributes/edit-the-options-in-a-select-field).

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Editing statuses | {{ fact:roles.can.fields.manage }} Adding, renaming, deleting, coloring and **Confetti** all count |
| **Done** | You can rename it. While it's the only status in the **Completed** section of **Status**, its menu has no **Delete status**, because a task needs a status that marks it complete |
| Reordering by hand | Not while a sort is set. Dragging within a column shows "Cards are sorted by" and the field. Clear the sort first |
| Lanes | **No lanes** or **Assignee**. A task with two assignees shows in both lanes |
| Long columns | Cards load in pages. Scroll down a column to load the next ones. With lanes on, a column in a lane that holds more cards ends with **Show** and the number left, such as "Show 3 more" |
| Your layout | Column order, hidden columns, filters, sort and lanes apply to you alone. The **Status** attribute's own order is where every member starts |
| Deleting a card | Moves the task to **Deleted records**. See [Restore a deleted record](/help/records/restore-deleted-records) |
