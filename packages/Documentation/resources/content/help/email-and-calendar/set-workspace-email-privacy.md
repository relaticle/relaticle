---
title: Set workspace email privacy
description: Owners and admins block addresses and domains for everyone, or protect conversations among them from other teammates, across every mailbox at once.
order: 6
updated: "2026-12-05"
related: [help/email-and-calendar/choose-who-sees-your-email, help/workspace/manage-members-and-roles, help/email-and-calendar/connect-your-google-account]
---

Owners and admins list addresses and domains under **Workspace Settings**, **Email and Calendar**, **Email visibility**. **Blocked** hides their email and meetings from everyone, and **Protected** hides only conversations among protected addresses, from teammates who weren't part of them.

:::who
{{ fact:roles.can.email.manage }}
:::

::::steps
1. Open **Workspace Settings**, then **Email and Calendar**, then **Email visibility**.
2. Click **Add contacts**.
3. Enter **Email addresses**, or domains under **Domains**, pressing Enter after each.
4. Turn on **Include subdomains** to also cover addresses such as `user@mail.example.com` when you add `example.com`.
5. Click **Submit**. The new entries are **Protected**. To make one **Blocked**, click its level in the row and pick **Blocked**.
::::

![The Email visibility tab with the Accounts, Email visibility and Record creation tabs on the left, listing the two System default entries as Protected](/help-assets/email-and-calendar/set-workspace-email-privacy-1.png)

## Protected or Blocked

- **Protected**: hidden from teammates only when every participant of the email, or every attendee of the meeting, is protected. The mailbox owner still sees it, and so does anyone listed as an attendee of the meeting. A conversation that also includes someone unprotected still shows.
- **Blocked**: hidden from everyone, the mailbox owner included, when that address is on the email or event.

A person or company whose address is protected or blocked shows "Nothing to show here" on its **Emails** and **Meetings** tabs, even for conversations that include other people.

Your members' own addresses and their work domains are protected from the start. Those rows read **System default** and always apply. **Delete**, the trash icon in a row, removes an entry you added.

## Decide which records syncing creates

On **Record creation**, the choice under **Automatic record creation** sets what happens when a synced email or event involves someone who isn't in your CRM yet:

| Mode | What gets created |
|---|---|
| **All contacts** | A person for everyone who appears in members' emails and calendar events |
| **Selective contact creation** | A person only for someone a member has emailed, or who appears in a member's calendar events |
| **None** | Nothing. Emails and events still link to records you create yourself |

**Selective contact creation** is marked **Recommended** and is where a new workspace starts. It keeps newsletters and cold inbound mail out of your CRM.

**Automatically create company records** adds a company from a new person's email domain. It is unavailable when the mode is **None**. Click **Save** to apply your choice.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Domains you type | A value that isn't a domain is dropped, even though "Email visibility updated." still appears. Check the list after you submit |
| Addresses you type | Each must be a valid email address, or "The email addresses field must be a valid email address." stops the save |
| Records never created | Your members' own email domains, free mail domains such as gmail.com for companies, and automated senders such as no-reply addresses |
| A mode change | Affects only email and events synced afterwards. Records already created stay |
| One mailbox only | A member hides senders from just their mailbox with its **Mailbox-only blocklist**, see [Choose who sees your email](/help/email-and-calendar/choose-who-sees-your-email) |
