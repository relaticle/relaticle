---
title: Work through the steps
description: See who is on which step, say how it went, answer a question about a reply, and pause, reassign or stop one person or many at once.
order: 3
updated: "2026-12-27"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/see-the-results-of-a-sequence, help/tasks-and-notes/work-with-tasks]
---

Open the sequence, click **Recipients** and pick a person. You see the current step, the steps still to come and what already happened.

:::who
{{ fact:roles.can.records.create }}
:::

![The Recipients tab of a sequence. A person's current step is a task to call them, with the buttons Done and Contact made, above the list of steps](/help-assets/sequences/work-through-the-steps-1.png)

## Say how it went

- For an email, send it from your connected mailbox. Relaticle finds it and closes the step for you.
- For a task, such as a call or a quote, click **Done**.
- When you reached the person in any way, click **Contact made**. That ends the run, whatever step it is on.

If you sent it from a mailbox that isn't connected, click **Log sent email**.

When you click one of these, enter when you did it under **When it happened** and confirm. The next wait counts from that time.

You can also mark the task as done under **Tasks**. That logs the step for you. When a step ends without being done, its task leaves your task list and stays in the history of the run.

## Change one person's run

**Pause** and **Resume** sit next to the current step. A button that doesn't fit in the row moves to **More actions**. **Skip step**, **Reassign**, **Record opt-out** and **Stop** are under **More actions**. While an email waits for approval or a step is held, **Skip step** is a button too. Pausing or stopping asks for a reason.

## Change many at once

Click the **Select people** icon above the list and tick the people, or tick everyone in the list. Set a filter first to act on a group, such as one owner's people. Then click **Pause**, **Resume** or **Stop**.

**Resume** can wait for a day you choose under **Continue on**.

## Answer a question about a reply

A reply in the same conversation ends the run by itself. When Relaticle isn't sure, it pauses the run and asks its owner. For example, Maya writes a new email instead of replying, and Relaticle asks "Is this about the sequence?"

- **Yes. End the run** counts it as a reply. Only the owner of the run can say yes.
- **No. Keep going** continues with the step where it stopped.

If nobody answers within {{ fact:sequences.listen_days }} days, the run ends.

An automatic reply such as "I'm out of office until 12 January" pauses the run until the day after that date. Relaticle reads the date from English replies only. For other languages it asks you.

## When a run needs you

A run also waits for its owner when an email needs approval or a step failed. The owner gets a notification in the **Inbox**, and **Review** opens the run. The notification goes away once nothing waits for a decision. The filter **Needs a decision** under **Recipients** lists every run that waits.

If AI could not write [its part of an email](/help/sequences/create-a-sequence#let-ai-write-a-part-of-the-email), the step is held and nothing is sent. Add what is missing to the record, or wait for new AI credits if they ran out. If the AI service itself fails, Relaticle tries three times within a few minutes before it holds the step. Then the owner clicks **Check again**. **Skip step** moves on without the email, unless the step is **Required**.

## When a run ends by itself

A run ends after its last step, or earlier when there is nothing left to chase. Open **Settings** and look under **Exits**.

- **Recipient replies** is always on. A reply from the recipient ends the run. A reply from someone else in the conversation doesn't.
- **Meeting booked** ends the run when a new meeting with the person is confirmed on the owner's calendar.
- **Opportunity stage** ends it when the opportunity reaches a stage you choose. A stage the sequence set itself doesn't end its own run.

A reply that comes up to {{ fact:sequences.listen_days }} days after the last step still counts. The owner gets a note in the **Inbox** for every reply.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Replies, meetings and sent email | Need a connected [Google](/help/email-and-calendar/connect-your-google-account) or [Microsoft](/help/email-and-calendar/connect-your-microsoft-account) mailbox. Only email newer than the connection counts |
| Sent email | Closes the step that is due when it goes to the address of the run, from the mailbox of the run's owner or of the person who has the task. Relaticle doesn't check the text, so any email to that address counts |
| Two sequences for one address | Relaticle links the sent email to both and closes neither step. Click **Log sent email** in the right one |
