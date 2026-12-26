---
title: Enroll people in a sequence
description: Start a published sequence for one person or up to a thousand. Choose the mailbox it sends from and the day it starts, and check the dates first.
order: 2
updated: "2026-12-25"
related: [help/sequences/work-through-the-steps, help/sequences/start-a-sequence-from-a-trigger, help/sequences/let-steps-run-without-a-person]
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

![The enroll window with two people who are ready. Send from and Start on are at the top, and the plan of one person shows the date of each step](/help-assets/sequences/enroll-people-in-a-sequence-1.png)

## Choose the mailbox and the day

**Send from** appears when the sequence sends email. It lists your own mailboxes and those of teammates who allowed this sequence.

Pick a teammate's mailbox, and that teammate owns the people you enroll. Their replies, drafts and tasks go to that teammate.

If the mailbox you need isn't there yet, click **Ask** with the teammate's name. They find your question in their **Inbox**, under **Requests**, and click **Allow** or **Deny**. Once they allow it, everyone who can enroll people in this sequence can send from that mailbox, until the teammate [stops it](/help/sequences/let-steps-run-without-a-person#allow-a-mailbox).

**Start on** sets the day the sequence starts. It is today unless you pick a later day.

## Check the plan

The window lists the records on one side and the plan of the chosen record on the other. You can change the wording or a wait for that one record. A step that runs without a person can't be changed there.

| Mark | Meaning |
|---|---|
| **Ready** | Starts when you click **Enroll** |
| **Needs review** | You still need to choose something, such as the person or the email address |
| **Skipped** | Can't start now. The reason is shown |

A person's only email address is chosen for you. When a person has several, click **Choose an address** and pick one. With **No address**, email steps that Relaticle would send are held.

If the person already has open follow-ups in another sequence, the new run waits until its owner clicks **Start anyway**.

## Start a long list

In a list, show up to 100 rows on a page and tick the box at the top to select them all. Go to the next page and tick it there too. Your selection stays from page to page.

Select more than {{ fact:sequences.max_records }} records, and the window asks only for the sequence, the mailbox and the day. It also shows the day the first email to the last person leaves, because emails go out a few minutes apart.

Click **Enroll**. People who are ready start in the background, and you can close the window. At the end you see how many started, how many need a choice and how many were skipped.

Click **Review** to settle the ones that need a choice, {{ fact:sequences.max_records }} at a time. If you closed the window, find them under **Recipients** in the sequence. Only you see them there, for {{ fact:sequences.review_days }} days.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Records in one go | Up to {{ fact:sequences.max_selection }} from a list. In the sequence itself, up to {{ fact:sequences.max_records }} |
| Companies | A company needs a linked person before it can start |
| Same record twice | One open run per sequence. When it has ended, **Restart** starts a new one |
| Running enrollments | Keep the version they started on. Publishing changes only new ones |
| **New enrollments** off | Stops new records from starting. The ones already running go on, unless you also stop them |
| Rela | Enrolls up to {{ fact:sequences.max_records }} records in one go, from your own mailbox only. A run that sends email by itself has its own approval button, apart from the rest of the plan |
