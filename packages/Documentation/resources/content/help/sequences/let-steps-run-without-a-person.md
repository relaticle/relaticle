---
title: Let steps run without a person
description: Let a sequence send email, add notes or change fields by itself. An owner or admin allows each version first, and can take it back.
order: 4
updated: "2026-12-24"
related: [help/sequences/work-through-the-steps, help/email-and-calendar/connect-your-google-account, help/workspace/manage-members-and-roles]
---

Publish the sequence, open its **Settings** and click **Activate version 1** under **Work without a person**. Until then these steps are held, and nothing is sent.

:::who
{{ fact:roles.can.members.manage }} Members can prepare the steps, and each person allows their own mailbox.
:::

## What needs activation

| Step | What it does once active |
|---|---|
| **Note** | Adds a note to the enrolled record |
| **Record change** | Sets or clears fields on a company, person or opportunity |
| Email set to **Draft for review** | Prepares the email, then waits until its sender approves the exact message |
| Email set to **Send automatically** | Sends the email with no further click |

You choose this for each email step in the editor, under **When due**. Every email starts as **Remind a person**.

## Activate a version

::::steps
1. Publish the sequence.
2. Open **Settings** and read **Work without a person**. It lists every step, its timing, the text and who can be enrolled.
3. As an owner or admin, click **Activate version 1**. The number is the version you published.
4. If the sequence sends email, each person who owns enrollments clicks **Allow my mailbox** on the same page.
::::

Reminder tasks go on as usual in the meantime. A new version needs its own activation, because its steps may have changed.

To take it back, click **Revoke**: these steps stop for every record on that version. **Stop allowing** stops email from one mailbox only.

## How email is sent

An email leaves from the mailbox of the person who owns the enrollment, during the active days and hours in **Settings**. It carries an unsubscribe link, and mail apps that support it show their own unsubscribe button.

For a **Draft for review** step, the sender opens **Recipients**, reads the message and clicks **Approve and queue**.

A step is held, with the reason shown, when a check fails. Examples are a disconnected mailbox, a missing value or an address that opted out. Fix the cause, then the owner clicks **Check again**.

If your mail provider doesn't confirm an email, Relaticle never sends it again by itself. Look in your **Sent** folder, then mark it as sent or send it again.

## Suppressed addresses

No sequence in the workspace sends to a suppressed address. A reminder for it still becomes a task, with a notice.

| Reason | Can it be lifted? |
|---|---|
| The person clicked the unsubscribe link | No |
| You chose **Record opt-out** in a run's **More actions** menu | Yes, by an owner or admin |
| Their email hard-bounced | Yes, by an owner or admin |

On **Sequences**, click **Suppressed addresses** to see the list, add an address or **Lift** one.

## When a value changed meanwhile

A **Record change** step never overwrites a value that someone edited after the run started. It shows the value at enrollment, the value now and the value it would set. The enrollment owner clicks **Apply the change** or skips the step.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Email | Needs a connected [Google](/help/email-and-calendar/connect-your-google-account) or [Microsoft](/help/email-and-calendar/connect-your-microsoft-account) mailbox that can send |
| Calls and tasks | Always done by a person |
| Record change | Never deletes a record or creates one |
| Rela and connected AI assistants | Can prepare these steps and can't activate them |
| An owner or admin leaves | What they activated stops until another owner or admin reviews it |
