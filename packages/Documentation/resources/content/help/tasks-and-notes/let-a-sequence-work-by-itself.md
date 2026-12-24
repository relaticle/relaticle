---
title: Let a sequence work by itself
description: Let a sequence add notes, change fields, send email or start on its own. An owner or admin allows each part first, and can take it back.
order: 5
updated: "2026-12-24"
related: [help/tasks-and-notes/follow-up-with-a-sequence, help/email-and-calendar/connect-your-google-account, help/workspace/manage-members-and-roles]
---

A sequence creates tasks for people until an owner or admin allows more. Open its **Settings** and click **Activate version** under **Work without a person**, and it can also add notes, change fields and send email.

:::who
{{ fact:roles.can.members.manage }} Members can prepare the steps and the trigger, and each person allows their own mailbox.
:::

## What needs activation

| Step | What it does once active |
|---|---|
| **Note** | Adds a note to the enrolled record |
| **Record change** | Sets or clears fields on a company, person or opportunity |
| **Email draft** | Prepares the email, then waits until its sender approves the exact message |
| **Automatic email** | Sends the email with no further click |

You add **Note** and **Record change** steps in the editor. The editor adds emails as reminders. To change one, open the sequence, click **Ask Rela** and say "send step 2 automatically" or "prepare step 2 as a draft for me to approve". Rela is the built-in AI assistant, and it can't activate anything.

## Activate a version

::::steps
1. Publish the sequence.
2. Open **Settings** and read **Work without a person**. It lists every step, its timing, the text and who can be enrolled.
3. As an owner or admin, click **Activate version** with its number.
4. If the sequence sends email, each person who owns enrollments clicks **Allow my mailbox** on the same page.
::::

Until then these steps are held, and nothing is sent. Reminder tasks go on as usual. A new version needs its own activation, because its steps may have changed.

To take it back, click **Revoke**: these steps stop for every record on that version. **Stop allowing** stops email from one mailbox only.

## How email is sent

An email leaves from the mailbox of the person who owns the enrollment, during the active days and hours in **Settings**. It carries an unsubscribe link. For an **Email draft** step, the sender opens **Recipients**, reads the message and clicks **Approve and queue**.

A step is held, with the reason shown, when a check fails. Examples are a disconnected mailbox, a missing value or an address that opted out. Fix the cause, then the owner clicks **Check again**.

If your mail provider doesn't confirm an email, Relaticle never sends it again by itself. Look in your **Sent** folder, then mark it as sent or send it again.

## Suppressed addresses

An address is suppressed when the person unsubscribes, when their email hard-bounces, or when you choose **Record opt-out** in a run's **More actions** menu. No sequence in the workspace sends to it again. A reminder still becomes a task, with a notice.

On **Sequences**, click **Suppressed addresses** to see the list or add one. An owner or admin can **Lift** an address.

## Start from a trigger

A trigger proposes a record when it is created, or when a single-choice field changes to a value you pick. For example, an opportunity moves to Proposal, and the sequence "Proposal follow-up" proposes it.

::::steps
1. In the editor, click **Add trigger** in the first card.
2. Choose the **Record type** and the **Event**. Under **Sources**, choose whether imports and mailbox sync count too.
3. Publish the sequence.
4. As an owner or admin, open the card again and click **Turn on**.
::::

Each match then waits under **Recipients** until someone clicks **Accept and start** or **Dismiss**. Once you trust it, click **Start by itself**: each clear match starts with no review, and you own the run. A match that needs a decision still waits.

## When a value changed meanwhile

A **Record change** step never overwrites a value that someone edited after the run started. It shows the value at enrollment, the value now and the value it would set. The enrollment owner clicks **Apply the change** or skips the step.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Email | Needs a connected [Google](/help/email-and-calendar/connect-your-google-account) or [Microsoft](/help/email-and-calendar/connect-your-microsoft-account) mailbox that can send |
| Email mode in the editor | Shown there, but changed through Rela, the API or a connected AI assistant |
| Calls and tasks | Always done by a person |
| Triggers | Only records that change after the trigger is on. Records that already match are never proposed |
| Trigger fields | Single-choice fields only |
| Trigger filters | Set by asking Rela. The editor can only remove one |
| Record change | Never deletes a record or creates one |
| New version | Starts not activated and with its trigger off |
| An owner or admin leaves | What they activated stops until another owner or admin reviews it |
