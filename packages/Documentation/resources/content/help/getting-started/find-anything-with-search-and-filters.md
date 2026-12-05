---
title: Find anything with search and filters
description: Press ⌘K to search every record by its name or title, or use Filter above a list to narrow it by an attribute. A saved view keeps your filters.
order: 7
updated: "2026-12-04"
related: [help/getting-started/use-custom-fields, help/records/export-your-data, help/getting-started/import-your-existing-data]
---

Press **⌘K** (**Ctrl K** on Windows and Linux) or click **Search** in the sidebar to find any record by its name or title. To narrow a list instead, click **Filter** above it and pick an attribute and a condition.

::::steps
1. Press **⌘K**, or click **Search** in the sidebar.
2. Type any part of a name. Results appear grouped by record type, such as **Companies**, **People** and **Opportunities**.
3. Click a result to open it.
::::

![The sidebar search with Lin typed in, and results grouped under Companies (Linear, Duolingo), Opportunities (Linear Enterprise Rollout, Stripe Billing Migration) and People (Ingrid Lindqvist)](/help-assets/getting-started/find-anything-with-search-and-filters-1.png)

## Filter a list

::::steps
1. Open a list, such as **Opportunities**, and click **Filter** in the row above it. Once a filter is set, the button shows as **+**.
2. Pick an attribute. Type to narrow the list of attributes.
3. Pick a condition, such as **is any of**, **in the next** or **greater than**.
4. Enter or pick a value. The list updates once the filter is complete.
::::

![The filter row above the Opportunities list with three chips: Stage is any of Qualification, Proposal/Price Quote, Close Date in the next 60 days, and Amount greater than $16,000.00](/help-assets/getting-started/find-anything-with-search-and-filters-2.png)

Each filter shows as a chip. Click its attribute, condition or value to change it, or click **⋮** on the chip, then **Remove filter**. A record must match every chip to stay in the list. When the filters hide every record, click **Clear filters**.

The **Companies**, **People**, **Opportunities** and **Tasks** lists and the **All notes** view have no search box. To find a record by name in one, filter on **Name** (**Title** for tasks and notes) with **contains**. The **Cards** view of notes and a record's **People**, **Tasks** and **Notes** tabs do have a **Search** box.

## Dates that stay relative

Pick **in the past**, **in the next** or **this** to filter by a period, such as the next 60 days or this month, in days, weeks, months, quarters or years. A saved view keeps the period relative, so it moves with the calendar. **Today** works the same way.

An attribute that holds members lists you first, as your name followed by **(me)**.

## Deleted records

**Deleted records** sits at the bottom of the attribute list. Its chip shows deleted records with the rest (**included**) or on their own (**only**). Click the second part of the chip to switch. You see it only if you're allowed to see deleted records.

## Sort and group

Click **Sort** and pick the column to order the list by. **Add sort** breaks ties with another column, and you drag a row by its handle to change which sort comes first. Each row switches between ascending and descending, and its X removes it.

On **Tasks**, **Group** groups the list by status or priority.

## Saved views

A view saves itself. Change a filter, sort, grouping, column or column name while a view is open, and the view keeps the change. To start another view from what's on screen, open the view switcher, such as **All opportunities**, and pick **Create new view**.

The switcher lists your views, with the built-in ones among them: **All companies** and the like, plus **Pipeline** on Opportunities, **Board** on Tasks and **Cards** on Notes. Drag a row to reorder the list, or use **Move up** and **Move down** in its menu. The view at the top is the one a page opens on when you come from the sidebar.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| What search reads | Names and titles only. An email address, a domain or a note's body finds nothing. Filter the list on that attribute instead |
| Attributes you can't filter | Textarea, Rich Editor and Color Picker attributes, encrypted attributes and deactivated ones. An attribute doesn't need **Visible in List** to be filtered |
| Combining filters | Chips combine with AND. For OR and NOT, use the `filter` object the REST API, the MCP server and Rela, the built-in AI assistant, accept. [The MCP reference](/developers/mcp/reference) has the grammar |
| Views | A view is yours alone. Your teammates keep their own |
