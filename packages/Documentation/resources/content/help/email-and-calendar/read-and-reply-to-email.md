---
title: Read and reply to email on a record
description: Open the Emails tab on a company, person or opportunity to read the synced email you can see, then reply, forward or write a new email from there.
order: 3
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-google-account, help/email-and-calendar/send-email-to-many-people, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/request-access-to-an-email]
---

Open a company, person or opportunity and click its **Emails** tab to read the synced conversations it is part of, as far as each mailbox's sharing level allows. Open an email and click **Reply**, **Reply all** or **Forward**, or click **Compose email** at the top of the record to write a new one.

::::steps
1. Open the record and click its **Emails** tab. **Search emails…** narrows the list.
2. Click a row to open the email. The reader shows the sender and the recipients, plus the message and any attachments when your access allows.
3. Click **Reply**, **Reply all** or **Forward**.
4. Write your message and click **Send email**. "Email queued" appears with **Undo** for {{ fact:email.undo_seconds }} seconds, then it is sent from your mailbox as your send limits allow.
::::

![A person's Emails tab listing four conversations, two fully visible and two from a teammate's mailbox with a Request access button](/help-assets/email-and-calendar/read-and-reply-to-email-1.png)

## What a row shows

Each row shows the subject, the participants, the first line and the mailbox it came through, as **via** and a name. Relaticle puts an email on a person whose email address is on it, and on a company whose domain is.

A row from a teammate's mailbox shows only what that teammate shares. A hidden subject reads **(subject hidden)**, and **Request access from** with their name asks them for more. See [Request access to an email from a teammate](/help/email-and-calendar/request-access-to-an-email).

On your own email, the reader also has **Sharing**, which sets who can see that one email, and **Summarize thread**, which writes an AI summary when you can see the message.

## Write a new email

Click **Compose** on the **Emails** tab, or **Compose email** at the top of the record. **To** starts with the person's email address. On a company it is a person at that company, and on an opportunity its **Point of Contact**. It stays empty when there is none.

- **From** picks the connected account to send from. **CC** and **BCC** add their fields.
- **Insert variable** adds a merge tag: **Full name**, **Company**, **Phone number**, **Job title**, **LinkedIn** or **Today's date**.
- **Attach files**, **Signature** and **Use template** sit below the message.

Close the composer before sending and the message is saved as a draft. Without a connected mailbox, **Compose email** opens **Email and Calendar** so you can connect one.

## Add a signature

In the composer, click **Signature**, then **New signature**. Enter a **Signature name** and the **Signature**, and turn on **Use as my default signature** to add it to every email from that account. The account's **Signatures** tab under **Workspace Settings** lists and edits them too.

## Follow what you sent

**Emails** in the sidebar has three tabs for your own outgoing mail:

- **Drafts**: messages you closed before sending. **Continue writing** reopens one.
- **Outbox**: email waiting to go, under **Queued**, **Scheduled**, **Sending**, **Failed** and **Sent in the last 24 hours**. **Cancel** stops a queued email, **Reschedule** changes its **Send at** time, and **Retry** sends a failed one again. Email that a [sequence](/help/sequences/let-steps-run-without-a-person) sends from your mailbox waits here too. Cancelling one pauses the sequence for that person.
- **Templates**: messages saved to reuse.

If the composer shows "Relaticle can't send from this account yet.", the account was connected without send access. Click **Grant permission** and allow it at Google or Microsoft.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Subject | Required, up to {{ fact:email.subject_max_length }} characters |
| Message | Required. Sending a blank one shows "Write a message before sending." |
| Attachments | Each file up to {{ fact:email.max_attachment_size }}, all of them together up to {{ fact:email.max_attachments_total }}. A Microsoft mailbox allows less, see [Connect your Microsoft account](/help/email-and-calendar/connect-your-microsoft-account#limits-and-what-it-cant-do) |
| Undo | {{ fact:email.undo_seconds }} seconds after **Send email**. After that, **Cancel** in the **Outbox** stops it while it still waits |
| Outbox | Up to {{ fact:email.max_queued }} of your emails can wait to send at once, scheduled ones included. Past that, sending shows "Could not queue the email" |
| **Signature name** | Up to {{ fact:email.signature_name_max_length }} characters |
| Another member's email | Only at the level they share. You can't reply from a mailbox that isn't yours |
