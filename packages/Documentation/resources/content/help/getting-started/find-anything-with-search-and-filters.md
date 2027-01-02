---
title: Find anything with search and filters
description: Press / to search every record by name, email, domain or text, and ⌘K for quick actions. Use Filter above a list to narrow it. A saved view keeps your filters.
order: 7
updated: "2026-12-26"
related: [help/getting-started/use-custom-attributes, help/records/export-your-data, help/getting-started/import-your-existing-data]
---

Press `/` to find any record by its name, email, domain, phone number or text. Press **⌘K** (**Ctrl K** on Windows and Linux) or click **Search** in the sidebar to run a quick action or find a record.

::::steps
1. Press `/`.
2. Type a name, an email, a domain or any text the record holds. The best match comes first.
3. Move through the results with the arrow keys, or click one. The panel on the right shows the highlighted record's attributes.
4. Press **Enter** or click the highlighted record to open it, or **⌘Enter** (**Ctrl Enter**) to open it in a new tab.
::::

![The search window with linear typed in. Linear comes first, then an opportunity, a task and a person at Linear. The panel on the right lists the company's attributes](/help-assets/getting-started/find-anything-with-search-and-filters-1.png)

If nothing fits, pick **Create** at the end of the list. Choose a type, and its form opens with your text as the name.

On a phone, search is a page of its own. It groups the results by record type.

## Quick actions

Press **⌘K** on any page. The window lists what you can create, the pages you can go to and help. Type to narrow the list. Matching records appear below the actions. When no record matches, you can create one from your text. With a mailbox connected, your next and most recent meetings come first.

On a list, the window also offers actions for the open view. You can create a view, add a column, email the rows you selected or keep a saved view in your favorites.

| Key | What it does |
|---|---|
| `/` | Search records |
| **⌘K** | Open quick actions. With a record highlighted, open its actions, such as **Copy domain** or **Create task** |
| `T` | Create a task |
| `N` | Create a note. Choose the record it's about, or **Create without a record** |
| **Tab** | Open a new chat with Rela, the built-in AI assistant, with your text in the message box |
| **Escape** | Go back one step, then close the window |

The single-letter keys and `/` do nothing while you type in a field or have a form open.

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
| What search reads | Names, titles, emails, domains, phone numbers, record IDs and text attributes, with note bodies and task descriptions. It shows up to 20 records and skips encrypted and deactivated attributes |
| Attributes you can't filter | Long text, Rich editor and Color picker attributes, older encrypted attributes and deactivated ones. A column you hid can still be filtered |
| Combining filters | Chips combine with AND. For OR and NOT, use the `filter` object the REST API, the MCP server and Rela, the built-in AI assistant, accept. [The MCP reference](/developers/mcp/reference) has the grammar |
| Views | A view is yours alone. Your teammates keep their own |
