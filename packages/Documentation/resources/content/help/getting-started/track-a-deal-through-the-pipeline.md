---
title: Track an opportunity through the pipeline
description: An opportunity is a sale in progress. Create it with New opportunity, then drag its card across the Pipeline board as the sale moves forward.
order: 3
updated: "2026-12-04"
related: [help/getting-started/add-your-first-person, help/records/opportunity-records, help/custom-attributes/edit-the-options-in-a-select-field]
---

An opportunity is a sale in progress, shown as a card in its stage's column on the **Pipeline** board under **Opportunities**. When the sale moves forward, drag the card into the next column, and the new stage saves as you drop it.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Click **Opportunities** in the sidebar. The page opens on **Pipeline**, the board.
2. Click **New opportunity**.
3. Type a name into **Name**. Pick a **Company** and a **Point of Contact**, and fill in **Amount** and **Close Date** if you know them. **Stage** starts at the first stage.
4. Click **Create**. The card appears in its stage's column.
5. When the sale moves on, drag the card into the next column. Each column shows how many cards it holds.
::::

![The Pipeline board with opportunities for Airbnb, Stripe, Notion, Linear, Apple and Vercel in the Prospecting, Qualification and Needs Analysis columns](/help-assets/getting-started/track-a-deal-through-the-pipeline-1.png)

## Change the stage from the record

Open the opportunity, click **Edit**, choose a new **Stage** and click **Save changes**. The record's **Activity** shows who changed the stage and when, wherever the change was made.

## Arrange the board

Click **View settings** at the top of the board. Under **Visible columns**, switch a stage off to hide its column, or switch on **Show No Stage** to add a column for opportunities with no stage. **Grouped by** builds the columns from another single-choice attribute instead of **Stage**.

## Rename or add stages

**Stage** is a select attribute, so its options are the stages. Click your workspace name at the top of the sidebar, then **Workspace Settings**, **Custom attributes** and **opportunities**, and choose **Edit** in the **Stage** row's menu. There you can rename, recolor, reorder or add the stages themselves, as [Edit the options in a select attribute](/help/custom-attributes/edit-the-options-in-a-select-field) explains.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Required | Only **Name** |
| Starting stages | Prospecting, Qualification, Needs Analysis, Value Proposition, Id. Decision Makers, Perception Analysis, Proposal/Price Quote, Negotiation/Review, Closed Won and Closed Lost. A workspace set up for customer success, recruiting, fundraising or investing starts with stages for that work instead |
| Stage | One stage per opportunity |
| Deleting **Stage** | **Stage** is a **System** attribute, so you can edit it but not delete it |
