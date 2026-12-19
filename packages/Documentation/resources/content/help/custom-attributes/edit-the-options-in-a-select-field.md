---
title: Edit the options in a select attribute
description: Rename, reorder, recolor, add or remove the choices of a select, including pipeline stages and task statuses, from its settings or from the board.
order: 4
updated: "2026-12-11"
related: [help/custom-attributes/add-and-manage-fields, help/getting-started/track-a-deal-through-the-pipeline, help/tasks-and-notes/use-the-task-board]
---

Choose **Edit** in the attribute's row menu under **Workspace Settings**, **Custom attributes**, change its options and click **Save changes**, and forms, filters and boards use the new options. Renaming an option keeps each record on it, and a removed option is cleared from the records that used it.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Click your workspace name at the top of the sidebar, then **Workspace Settings**, then the **Custom attributes** tab.
2. Pick the record type: **Opportunities** for **Stage**, **Tasks** for **Status** and **Priority**.
3. Choose **Edit** in the attribute's row menu.
4. Type over an option's name to rename it, or click **Add option** to add one.
5. Drag the arrows at the start of a row to reorder, or click the bin at its end to remove the option.
6. With **Color the options** on, pick each option's color in the box beside its name.
7. Click **Save changes**.
::::

![The options of Stage in the Edit attribute form, each pipeline stage with its reorder handle, color box, name and bin, and Add option below](/help-assets/custom-attributes/edit-the-options-in-a-select-field-1.png)

The boards build their columns from the options. A column order you set on a board, and the columns you hide there, apply on top. Renaming Prospecting to New lead relabels that column, and a new option adds a column.

## Sections of a status attribute

**Stage** and the task **Status** are status attributes. Their options sit in four sections: **Not started**, **Started**, **Completed** and **Cancelled**. The section says what an option means, whatever its name. A task in **Completed** is done, and an opportunity in **Completed** is won.

Click **Add option** under a section to add an option there. To move one, click the arrows at the end of its row, pick the **Section** and click **Move**. An option that sits in no section yet shows under **Uncategorized**, and its records count as open until you move it.

## Edit stages on the board

On the opportunities board, click a column's header. Rename the stage in **Name of this stage**, choose a color, or pick **Delete stage**. **Add stage** after the last column adds one. **Collapse stage** and **Hide stage** change the board's layout and leave the options alone. The task board offers the same with status in place of stage.

Before deleting, the board says how many records will lose their stage, for example "3 opportunities will have no stage." Those records show in the **No Stage** column when it is on in **View settings**.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Option names | Must differ within one attribute, ignoring case |
| At least one option | Select, Multi-select, Radio, Toggle buttons and Checkbox list keep one. The board refuses to delete the last stage, or the last one still visible |
| **Completed** section | A status attribute keeps at least one option there. The settings page, the board and Rela, the built-in AI assistant, refuse to delete the last one or move it out. Renaming it is fine |
| Options per attribute | Up to {{ fact:attributes.max_options }}, on the settings page, the board and in Rela |
| Removing an option in settings | Clears it from every record that used it, with no undo. |
| Colors | Only Select, Multi-select and Tags attributes with **Color the options** on |
