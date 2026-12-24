---
title: Follow up with a sequence
description: A sequence is a list of follow-up steps with a wait before each one. Publish it, enroll a person, and each step becomes a task on its day.
order: 4
updated: "2026-12-24"
related: [help/tasks-and-notes/let-a-sequence-work-by-itself, help/tasks-and-notes/work-with-tasks, help/ai-assistant/approve-what-the-assistant-changes]
---

Click **Sequences** in the sidebar, then **New sequence**, add your steps, publish them and click **Enroll** to start one for a person. Each step becomes a task on its day, and you say how it went before the next one is planned.

:::who
{{ fact:roles.can.records.create }}
:::

For example, a sequence sends you a task to email a recap on the day of a demo, a task to call two days later, and a task to close the loop after that. If the person replies, you stop there.

## Build and publish it

::::steps
1. Click **Sequences** in the sidebar, then **New sequence**. Enter a **Name**, such as "Follow up after a demo".
2. Click **Add step to sequence** and pick a step.
3. Give the step a title. An email step also has a **Subject** and a **Message**. Type two opening braces in the message to insert a variable, such as the person's first name.
4. Set the wait before each step in calendar days or business days. The line above step 1 says when it starts, such as **right away**.
5. Click **Publish version 1**. The status panel opens.
6. Switch on **New enrollments**.
::::

![A sequence in the editor. Step 1 starts right away and is an email reminder with a subject and a message, followed by a wait and a call reminder](/help-assets/tasks-and-notes/follow-up-with-a-sequence-1.png)

**Preview** shows the steps without the editing controls. Changes you make later stay in the draft until you publish again.

## The steps

| Step | What happens on its day |
|---|---|
| **Email reminder** | A task to send the email you wrote. Relaticle doesn't send it |
| **Call reminder** | A task to make a call |
| **Internal task** | A task for something else, such as preparing a quote |
| **Note** | Relaticle adds a note to the record, without a person |
| **Record change** | Relaticle sets or clears fields on the record, without a person |

**Note** and **Record change** steps wait until an owner or admin activates them. See [Let a sequence work by itself](/help/tasks-and-notes/let-a-sequence-work-by-itself).

A task goes to the **Enrollment owner** unless the step names another member. **If overdue** decides what happens when nobody answers a step in time:

- **Ask me** keeps the step open until you answer it or skip it.
- **Required** keeps it open and can't be skipped.
- **Expire at next step** closes it when the next step is due. The last step can't use it.

## Enroll people

You can start from four places:

- In the sequence, click **Enroll** and search for records.
- In a list such as **People**, tick the rows and click **Enroll in sequence**.
- On a record's page, click the **Enroll in sequence** icon.
- Ask Rela, the built-in AI assistant.

The window shows each record's plan with the real dates before anything starts. You can change the wording or a wait for one record there. A record marked **Needs review** is missing something, such as a person or an email address. Click **Enroll** when the plan is right.

If the person already has open follow-ups in another sequence, the new run waits until its owner clicks **Start anyway**.

## Work through the steps

Open the sequence and click **Recipients**. Pick a person to see the current step, the steps still to come and what already happened.

- For an email, send it from your mailbox and click **Log sent email**.
- For a call, click **No answer** to go on to the next step, or **Reached** to end the run.
- For a task, click **Complete task**.

Enter when you did it under **Actual attempt** and click **Confirm**. The next wait counts from that time. You can also mark the task as done under **Tasks**. That completes an **Internal task** step, but for an email or a call the sequence still asks for the outcome.

![The Recipients tab of a sequence. A person's current step is a call reminder, with buttons to log Reached or No answer, above the list of steps](/help-assets/tasks-and-notes/follow-up-with-a-sequence-2.png)

**Pause**, **Resume**, **Stop**, **Reassign** and **Skip step** act on one person's run. Pausing or stopping asks for a reason.

## When a sequence ends by itself

A run ends after its last step, or earlier when there is nothing left to chase. Open **Settings** and look under **Exits**.

- **Recipient replies** is always on. It works for an email linked to the run, so open the run and use **Link a sent email** after you send one.
- **Meeting booked** ends the run when a new meeting with the person is confirmed on the owner's calendar.
- **Opportunity stage** ends it when the opportunity reaches a stage you choose.

Replies and meetings need a [connected mailbox](/help/email-and-calendar/connect-your-google-account). If Relaticle isn't sure a reply belongs to the run, it pauses the run and asks the owner.

## Edit a sequence with Rela

Open a sequence, click **Ask Rela** and say what to change, such as "make the first email shorter" or "wait three business days before the call". Rela knows which sequence is open and shows the change on a card, with the old text and the new.

Click **Save** on the card. The open page updates by itself and marks each changed step with **Just changed**. Unsaved typing is saved to the draft when you send the message. If you type while the card waits, you choose between **Discard my changes** and **Save my draft instead**.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Steps | Up to {{ fact:sequences.max_steps }} in one sequence |
| Wait | 0 to {{ fact:sequences.max_wait_days }} days before a step |
| Records in one go | Up to {{ fact:sequences.max_records }} |
| Business days | Leave out Saturday and Sunday. Public holidays count as business days |
| Active days and hours | Monday to Friday, 09:00 to 17:00 in your time zone to start with. Change them in **Settings**, under **Schedule** |
| Running enrollments | Keep the version they started on. Publishing changes only new ones |
| **New enrollments** off | Stops new records from starting. The ones already running go on |
| Deleting | A sequence can be renamed but not deleted. Switch off **New enrollments** to retire it |
| Roles | Viewers can read a sequence and can't change it or enroll anyone |
