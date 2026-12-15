---
title: Send one email to many people
description: Select people or companies, click Send email, and write one message. Each person gets a separate copy, with merge tags filled in for them.
order: 4
updated: "2026-12-06"
related: [help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/connect-your-google-account, help/records/people-records]
---

Tick people or companies in their list and click **Send email** to write one message that goes to each person as a separate email. Up to {{ fact:email.max_queued }} of your emails can wait to send at once, and they leave at most {{ fact:email.default_hourly_limit }} an hour and {{ fact:email.default_daily_limit }} a day unless you changed your account's limits.

::::steps
1. Open **People** or **Companies**.
2. Tick the records you want to reach.
3. Click **Send email** in the bar that appears. Picking companies sends to the people at them.
4. The composer opens as **New mass email** with the recipients listed. **Add recipients** adds more.
5. Write the **Subject** and the message. **Insert variable** adds a merge tag such as **Full name** or **Company**, filled in for each person.
6. Click **Send emails**. The button shows how many will go out, and "Mass email queued" confirms it.
::::

Nobody sees the other recipients. **Send email** appears in the bar once you have a connected mailbox that can send.

You can also start from any new email: turn on **Mass sending** in the composer and add recipients there.

## Reuse a message with a template

Write the message, then click **Use template** and **Save as template** in the composer. Enter a **Template name** and turn on **Share with workspace** to let everyone use it. **Templates** under **Emails** lists them, and **New template** writes one from scratch.

## Watch it go out

A mass email waits in your outbox and leaves as the send limits allow, so a large one can take hours. Open **Emails**, then **Outbox**, to watch it, and select emails and click **Cancel selected** to stop what has not left yet. To change the limits, click the account under **Workspace Settings**, **Email and Calendar**, and set them on **General**. A blank limit uses the default.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Who gets it | Each person's first email address, once per address. People without one are skipped, and "Some recipients skipped" says how many |
| Nobody to send to | "No valid recipients" appears when none of the selected people has an email address |
| Send rate | {{ fact:email.default_hourly_limit }} an hour and {{ fact:email.default_daily_limit }} a day per account unless you set your own |
| Size of one send | Up to {{ fact:email.max_queued }} of your emails can wait in the outbox at once. A mass email that would pass that isn't queued at all, and "Could not queue the email" says why |
| Attachments | The same for every copy. Each file up to {{ fact:email.max_attachment_size }}, all together up to {{ fact:email.max_attachments_total }}. A Microsoft mailbox allows less, see [Connect your Microsoft account](/help/email-and-calendar/connect-your-microsoft-account#limits-and-what-it-cant-do) |
| Subject | Required, up to {{ fact:email.subject_max_length }} characters |
| **Template name** | Up to {{ fact:email.template_name_max_length }} characters |
| Undo | A mass email has no undo. Cancel what is still queued in **Outbox** |
