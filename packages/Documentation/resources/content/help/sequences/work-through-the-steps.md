---
title: Work through the steps
description: See who is on which step, log what you did, pause or stop a run, and find out why a sequence ended for one person.
order: 3
updated: "2026-12-24"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/tasks-and-notes/work-with-tasks]
---

Open the sequence, click **Recipients** and pick a person. You see the current step, the steps still to come and what already happened.

:::who
{{ fact:roles.can.records.create }}
:::

![The Recipients tab of a sequence. A person's current step is a task to call them, with the buttons Done and Contact made, above the list of steps](/help-assets/sequences/work-through-the-steps-1.png)

## Say how it went

- For an email, send it from your mailbox and click **Log sent email**.
- For a task, such as a call or a quote, click **Done**.
- When you reached the person in any way, click **Contact made**. That ends the run, whatever step it is on.

Enter when you did it under **When it happened** and click **Confirm**. The next wait counts from that time.

You can also mark the task as done under **Tasks**. That logs the step for you. When a step ends without being done, its task leaves your task list and stays in the history of the run.

## Change one run

**Pause**, **Resume**, **Stop**, **Reassign** and **Skip step** act on one person's run. Pausing or stopping asks for a reason.

## When a run needs you

A run waits for its owner when an email needs approval, a step failed, or a message may be a reply. The owner gets a notification in the **Inbox**, and **Review** opens the run. The filter **Needs a decision** under **Recipients** lists every run that waits.

## When a run ends by itself

A run ends after its last step, or earlier when there is nothing left to chase. Open **Settings** and look under **Exits**.

- **Recipient replies** is always on. A reply from the recipient ends the run. A reply from someone else in the conversation doesn't.
- **Meeting booked** ends the run when a new meeting with the person is confirmed on the owner's calendar.
- **Opportunity stage** ends it when the opportunity reaches a stage you choose. A stage the sequence set itself doesn't end its own run.

Relaticle knows the emails it sent for you. After you send one from your own mailbox, open the run and use **Link a sent email**, so a reply to it counts.

Replies and meetings need a connected [Google](/help/email-and-calendar/connect-your-google-account) or [Microsoft](/help/email-and-calendar/connect-your-microsoft-account) mailbox. If Relaticle isn't sure a reply belongs to the run, such as an out-of-office note, it pauses the run and asks the owner.
