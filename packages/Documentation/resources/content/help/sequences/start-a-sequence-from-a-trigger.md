---
title: Start a sequence from a trigger
description: Propose a record for a sequence when it is created or when a field changes, then review each match or let clear ones start alone.
order: 5
updated: "2026-12-25"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/custom-attributes/edit-the-options-in-a-select-field]
---

Open the sequence and click **Add trigger** in the first card. Each new match then waits for your review before anything starts.

:::who
{{ fact:roles.can.members.manage }} Members can set up the trigger, and an owner or admin turns it on.
:::

For example, an opportunity moves to Proposal, and the sequence "Proposal follow-up" proposes it.

## Set it up

::::steps
1. In the editor, click **Add trigger** in the first card.
2. Choose the **Record type** and the **Event**: a record is created, or a single-choice field changes to a value you pick.
3. To narrow it down, add filters under **Only records that pass this filter**, such as an amount greater than 1,000.
4. Under **Sources**, choose whether imports and mailbox sync count too.
5. Publish the sequence.
6. As an owner or admin, open the card again and click **Turn on**.
::::

## Review the matches

Each match waits under **Recipients** until someone clicks **Accept and start** or **Dismiss**. The person who turned the trigger on gets a notification in the **Inbox**.

Once you trust it, click **Start by itself**. Each clear match then starts with no review, and you own the run. A match that needs a decision still waits, such as an opportunity with no person on it.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Existing records | Only records that change after the trigger is on. Records that already match are never proposed |
| Fields | Single-choice fields only |
| Filter dates | Exact dates. A moving period such as "this week" isn't available |
| New version | Starts with its trigger off |
| **New enrollments** off | The trigger waits |
| Mailbox | A run a trigger starts sends from its owner's default mailbox |
| Steps that run without a person | Still need their own [activation](/help/sequences/let-steps-run-without-a-person) |
