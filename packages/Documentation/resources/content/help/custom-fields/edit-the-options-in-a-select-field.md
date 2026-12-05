---
title: Edit the options in a select attribute
description: Rename, reorder, recolor, add or remove the choices of a select, including pipeline stages and task statuses, from its settings or from the board.
order: 4
updated: "2026-12-05"
related: [help/custom-fields/add-and-manage-fields, help/getting-started/track-a-deal-through-the-pipeline, help/tasks-and-notes/use-the-task-board]
---

Choose **Edit** in the attribute's row menu under **Workspace Settings**, **Custom attributes**, change its options and click **Submit**, and forms, filters and boards use the new options. Renaming an option keeps each record on it, while records that used a removed option show no value.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Click your workspace name at the top of the sidebar, then **Workspace Settings**, then the **Custom attributes** tab.
2. Pick the record type: **opportunities** for **Stage**, **tasks** for **Status** and **Priority**.
3. Choose **Edit** in the attribute's row menu.
4. Type over an option's name to rename it, or click **Add Option** to add one.
5. Drag the arrows at the start of a row to reorder, or click the bin at its end to remove the option.
6. With **Enable Color Options** on, pick each option's color in the box beside its name.
7. Click **Submit**.
::::

![The options of Stage in the Edit attribute form, each pipeline stage with its reorder handle, color box, name and bin, and Add Option below](/help-assets/custom-fields/edit-the-options-in-a-select-field-1.png)

The boards build their columns from the options. A column order you set on a board, and the columns you hide there, apply on top. Renaming Prospecting to New lead relabels that column, and a new option adds a column.

## Edit stages on the board

On the opportunities board, click a column's header. Rename the stage in **Name of this stage**, choose a color, or pick **Delete stage**. **Add stage** after the last column adds one. **Collapse stage** and **Hide stage** change the board's layout and leave the options alone. The task board offers the same with status in place of stage.

Before deleting, the board says how many records will lose their stage, for example "3 opportunities will have no stage." Those records show in the **No Stage** column when it is on in **View settings**.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Option names | Must differ within one attribute, ignoring case |
| At least one option | Select, Multi Select, Radio, Toggle Buttons and Checkbox List keep one. The board refuses to delete the last stage, or the last one still visible |
| The done status | The board and Rela, the built-in AI assistant, refuse to rename or remove the task status that marks a task done. **Edit** under **Custom attributes** does not, so keep that status named Done there |
| Options per attribute | **Create new attribute**, the board and Rela stop at {{ fact:attributes.max_options }}. **Edit** under **Custom attributes** has no cap |
| Removing an option in settings | Records that used it show no value, and their edit form asks for another option before it saves |
| Colors | Only Select and Tags Input attributes with **Enable Color Options** on |
