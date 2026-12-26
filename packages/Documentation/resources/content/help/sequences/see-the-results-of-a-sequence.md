---
title: See the results of a sequence
description: Read the reply rate and the contact rate, compare steps and teammates, choose a period, and export the people behind the numbers.
order: 6
updated: "2026-12-25"
related: [help/sequences/work-through-the-steps, help/sequences/share-a-sequence, help/records/export-your-data]
---

Open the sequence, click **Recipients**, then **Insights**. You see how many people replied, how many people reached each step and why runs ended.

:::who
{{ fact:roles.can.records.view }}
:::

![Insights of a sequence with the reply rate, the contact rate, the people at each step and a chart of the people who started each week](/help-assets/sequences/see-the-results-of-a-sequence-1.png)

## Read the two rates

| Rate | What it counts |
|---|---|
| **Reply rate** | The people who replied, out of those who got an email |
| **Contact rate** | The people you reached, out of those who started. A reply, a booked meeting and **Contact made** all count |

For example, 40 people start and 30 of them have an email so far. 6 reply, and you reach 4 others by phone. The reply rate is 20%, 6 of 30. The contact rate is 25%, 10 of 40.

Each person counts once in a rate, also when they went through the sequence twice.

## Compare steps and teammates

The step table shows how many people reached each step, and how many of those who got its email replied to it.

When more than one member has people in the sequence, a second table shows the rates of each owner.

**Recorded** counts what happened, such as emails sent, replies and opt-outs. **Finished because** shows why runs ended. Click a number to list the people behind it. The chart shows the people by the week they started.

## Choose a period

Click **Started any time** and pick the last 30, 90 or 365 days, or enter **From** and **To**. The dates go by the day a person was enrolled, not by the day they replied.

## Export the list

Click **Export** to get the people in the list as a file. The filters and the search apply. Each row holds the record, the person, the email address, the owner, the status, why the run ended, the number of emails sent and the dates.

The file arrives in your **Inbox**, like any other [export](/help/records/export-your-data). {{ fact:roles.can.data.export }}

## Limits and what it can't do

| Limit | Detail |
|---|---|
| No connected mailbox | Relaticle can't find replies, so there is no reply rate |
| Late replies | Count up to {{ fact:sequences.listen_days }} days after the last step. A meeting after the end doesn't count |
| Opens and clicks | Not tracked |
| Deleted records | Left out of every number. A line below the tables says how many there are |
