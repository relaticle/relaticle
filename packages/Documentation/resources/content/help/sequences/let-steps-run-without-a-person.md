---
title: Let steps run without a person
description: Let a sequence send email, add notes or change fields by itself. An owner or admin allows each version first, and can take it back.
order: 4
updated: "2026-12-25"
related: [help/sequences/create-a-sequence, help/sequences/enroll-people-in-a-sequence, help/email-and-calendar/connect-your-google-account]
---

Publish the sequence, turn it on, then open its **Settings** and click **Activate version 1** under **Work without a person**. Until then these steps are held, and nothing is sent.

:::who
{{ fact:roles.can.members.manage }} Members can prepare the steps, and each person allows their own mailbox.
:::

## What needs activation

| Step | What it does once active |
|---|---|
| **Note** | Adds a note to the enrolled record |
| **Record change** | Sets or clears fields on a company, person or opportunity |
| Email set to **Draft for review** | Prepares the email, then waits until its sender approves the exact message |
| Email set to **Send automatically** | Sends the email with no further click. It can't hold an [AI text](/help/sequences/create-a-sequence#let-ai-write-a-part-of-the-email) |

You choose this for each email step in the editor, under **When due**. Every email starts as **Remind a person**.

## Activate a version

::::steps
1. Click **Publish**, then **Turn on**.
2. Open **Settings** and read **Work without a person**. It lists every step, its timing, the text and who can be enrolled.
3. As an owner or admin, click **Activate version 1**. The number is the version you published.
4. If the sequence sends email, each person whose mailbox it uses clicks **Allow my mailbox** under **Sending mailboxes**.
::::

Turn the sequence on before you activate it. An activation covers only what was reviewed. If the sequence was off, turning it on later needs a second activation. So does a mailbox that somebody connects to the workspace later.

Reminder tasks go on as usual in the meantime. A new version needs its own activation, because its steps may have changed.

To take it back, click **Revoke**: these steps stop for every record on that version.

## Allow a mailbox

An email leaves from the mailbox chosen under **Send from** when the person was enrolled. The owner of that mailbox allows it, for this sequence only.

A teammate can ask for your mailbox. The question waits in your **Inbox** under **Requests**. If you click **Allow**, the people enrolled from your mailbox are yours, with their replies, drafts and tasks.

To take it back, click **Stop allowing** in **Settings**. If you can't edit the sequence, you find **Stop allowing** on the **Sequences** page. An owner or admin can stop it too.

## What every email carries

Open **Settings** and look under **Emails**. Click **Publish** after a change.

| Setting | What it does |
|---|---|
| **One conversation** | On to start with. Each later email answers the one before it, with "Re:" and the first subject. Turn it off to give every email its own subject |
| **Signature** | On to start with. Adds the default [signature](/help/email-and-calendar/read-and-reply-to-email#add-a-signature) of the mailbox that sends |
| **Unsubscribe link** | Four texts to choose from, such as "Unsubscribe" or "Not the right person? Unsubscribe". The link itself always stays |

US law asks for a postal address in marketing email. To add yours, an owner or admin opens **Workspace Settings**, **General**, enters the **Postal address** under **Sequences** and clicks **Save**. It then stands under the unsubscribe link of every email a sequence sends.

The signature, the link and the address are only on email Relaticle sends. When a step reminds you to send the email, you add your own signature.

## When email goes out

Email leaves during the active days and hours in **Settings**, and at least {{ fact:sequences.gap_minutes }} minutes apart for each mailbox. Follow-ups go before first emails. A long list can therefore take days, and the [enroll window](/help/sequences/enroll-people-in-a-sequence#start-a-long-list) shows the day the first email to the last person leaves.

One mailbox sends up to {{ fact:sequences.daily_limit }} sequence emails a day. If you typed your own [send limit](/help/email-and-calendar/connect-your-google-account#manage-a-connected-account) for the mailbox, sequences use at most three quarters of it, so you can still write to people yourself.

For a **Draft for review** step, the sender opens **Recipients**, reads the message and picks one of three buttons:

- **Approve and queue** sends it at the next free time.
- **Edit** changes the subject and the text for this one person. The sequence and everyone else keep their text. The signature and the unsubscribe link stay, and an email that answers an earlier one keeps its subject.
- **Skip step** sends nothing and goes on with the next step. A **Required** step can't be skipped.

A step is held, with the reason shown, when a check fails. Examples are a disconnected mailbox, a missing value or an address that opted out. Fix the cause, then the owner clicks **Check again**. The email never switches to another mailbox.

If your mail provider doesn't confirm an email, Relaticle never sends it again by itself. Look in your **Sent** folder, then mark it as sent or send it again.

## Do-not-email list

No sequence in the workspace emails an address on this list. A reminder for it still becomes a task, with a notice.

| Why the address is on it | Can it be removed? |
|---|---|
| The person clicked the unsubscribe link | No |
| You chose **Record opt-out** in a run's **More actions** menu | Yes, by an owner or admin |
| An email to the person hard-bounced | Yes, by an owner or admin |

On **Sequences**, click **Do-not-email list** to see it, add an address or **Remove** one.

## When a value changed meanwhile

A **Record change** step never overwrites a value that someone edited after the run started. It shows the value at enrollment, the value now and the value it would set. The enrollment owner clicks **Apply the change** or skips the step.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Email | Needs a connected [Google](/help/email-and-calendar/connect-your-google-account) or [Microsoft](/help/email-and-calendar/connect-your-microsoft-account) mailbox that can send |
| A send limit of 1 | Leaves no email for sequences. Set the hourly and daily limit of the mailbox to 2 or more |
| Microsoft mailbox | A later email can wait up to a day until Outlook links the earlier one. After that it leaves as a new email |
| Tasks | Always done by a person |
| Record change | Never deletes a record or creates one |
| Rela and connected AI assistants | Can prepare these steps and can't activate them |
| An owner or admin leaves | What they activated stops until another owner or admin reviews it |
