---
title: Create a sequence
description: Add follow-up steps, set the wait before each one, and publish. You can also ask Rela to change a sequence while it is open.
order: 1
updated: "2026-12-24"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/ai-assistant/approve-what-the-assistant-changes]
---

Click **Sequences** in the sidebar, then **New sequence**, add your steps and publish them. Nothing starts until you [enroll a record](/help/sequences/enroll-people-in-a-sequence).

:::who
{{ fact:roles.can.records.create }}
:::

For example, a sequence reminds you to email a recap on the day of a demo, to call two days later, and to close the loop after that. If the person replies, it stops there.

## Build and publish it

::::steps
1. Click **Sequences** in the sidebar, then **New sequence**. Enter a **Name**, such as "Follow up after a demo".
2. Click **Add step to sequence** and pick a step.
3. Give the step a title. An email step also has a **Subject** and a **Message**.
4. Set the wait before each step in calendar days or business days. The line above step 1 says when it starts, such as **right away**.
5. Click **Publish** at the top of the page.
6. Click **Turn on**. The sequence now takes new enrollments.
::::

![A sequence in the editor. Step 1 starts right away and is an email reminder with a subject and a message, followed by a wait and a task to call the person](/help-assets/sequences/create-a-sequence-1.png)

Type two opening braces in a message to insert a variable, such as the person's first name. Relaticle fills it in for each record.

**Preview** shows the steps without the editing controls.

## Change it later

Relaticle saves each change to the draft by itself. New enrollments use the published version until you click **Publish** again.

An unfinished step, such as one without a title, holds back the whole draft. The top of the page then says **Not saved** and the reason. Finish the step and everything saves.

To drop changes you have not published, click the status next to **Preview**, then **Discard changes**. The draft goes back to the published version. You can't undo this.

## The steps

| Step | What happens on its day |
|---|---|
| **Email reminder** | A task to send the email you wrote. Relaticle doesn't send it |
| **Task** | A task for a person, such as a call, a LinkedIn message or a quote |
| **Note** | Relaticle adds a note to the record |
| **Record change** | Relaticle sets or clears fields on the record |

An email step can do more than remind you. Under **When due**, choose **Draft for review** or **Send automatically**. Both of these, and the **Note** and **Record change** steps, wait until an owner or admin activates them. See [Let steps run without a person](/help/sequences/let-steps-run-without-a-person).

A task goes to the **Enrollment owner** unless the step names another member. **If overdue** decides what happens when nobody answers a step in time:

- **Close it at the next step** is the default. The step closes when the next one is due. It waits when the next step runs without a person. The last step closes 14 days after its date.
- **Ask me** keeps the step open until you answer it or skip it.
- **Required** keeps it open and can't be skipped.

## Edit a sequence with Rela

Open a sequence, click **Ask Rela** and say what to change, such as "make the first email shorter" or "wait three business days before the call". Rela, the built-in AI assistant, knows which sequence is open and shows the change on a card, with the old text and the new.

Click **Save** on the card. The open page updates by itself and marks each changed step with **Just changed**.

Relaticle saves what you typed before your message goes out. If you change the sequence while the card waits, the card is out of date and can't be saved. Ask Rela again.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Steps | Up to {{ fact:sequences.max_steps }} in one sequence |
| Wait | 0 to {{ fact:sequences.max_wait_days }} days before a step |
| Business days | Leave out Saturday and Sunday. Public holidays count as business days |
| Active days and hours | Monday to Friday, 09:00 to 17:00 in your time zone to start with. Change them in **Settings**, under **Schedule** |
| Deleting | A sequence can be renamed but not deleted. Switch off **New enrollments** to retire it |
| Plan | On Relaticle Cloud, a paid plan. The [trial](/help/workspace/billing-and-plans) doesn't include sequences |
| Roles | Viewers can read a sequence and can't change it or enroll anyone |
