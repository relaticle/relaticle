---
title: Enroll people in a sequence
description: Start a published sequence for one record or a whole list. You see each record's plan with real dates before anything starts.
order: 2
updated: "2026-12-24"
related: [help/sequences/work-through-the-steps, help/sequences/start-a-sequence-from-a-trigger, help/sequences/create-a-sequence]
---

Open the sequence, click **Enroll**, search for a record and check its plan. Click **Enroll** again when the dates are right, and the first wait starts.

:::who
{{ fact:roles.can.records.create }}
:::

## Start one or many

You can start from four places:

- In the sequence, click **Enroll** and search for records.
- In a list such as **People**, tick the rows and click **Enroll in sequence**.
- On a record's page, click the **Enroll in sequence** icon.
- Ask Rela, the built-in AI assistant, such as "enroll Maya Brooks in the demo follow-up".

A record can be a person, a company or an opportunity. For a company or an opportunity, you choose who receives the emails.

## Check the plan

The window lists the records on one side and the plan of the chosen record on the other. You can change the wording or a wait for that one record. A step that runs without a person can't be changed there.

| Mark | Meaning |
|---|---|
| **Ready** | Starts when you click **Enroll** |
| **Needs review** | You still need to choose something, such as the person or the email address |
| **Skipped** | Can't start now. The reason is shown |

A person's only email address is chosen for you. When a person has several, you choose one.

If the person already has open follow-ups in another sequence, the new run waits until its owner clicks **Start anyway**.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Records in one go | Up to {{ fact:sequences.max_records }} |
| Same record twice | One open run per sequence. When it has ended, **Restart** starts a new one |
| Running enrollments | Keep the version they started on. Publishing changes only new ones |
| **New enrollments** off | Stops new records from starting. The ones already running go on |
| Rela | A run that sends email by itself has its own approval button, apart from the rest of the plan |
