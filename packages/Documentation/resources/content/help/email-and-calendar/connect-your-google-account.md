---
title: Connect your Google account
description: Click Connect Google account under Workspace Settings, then Email and Calendar, and your Gmail and Google Calendar sync onto your records.
order: 1
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-microsoft-account, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/see-meetings-and-link-them-to-records]
---

Open **Workspace Settings**, then **Email and Calendar**, and click **Connect Google account**. Allow the access Google lists, and Relaticle imports that mailbox and its calendar in the background while you keep working.

::::steps
1. Click the workspace name at the top of the sidebar and choose **Workspace Settings**.
2. Open the **Email and Calendar** tab. It opens on **Accounts**.
3. Click **Connect Google account**. The **Emails** page, a record's **Emails** tab and the **Meetings** panel on **Home** show the same button until a mailbox is connected.
4. Choose the account at Google and allow the access it lists.
5. Google sends you back to Relaticle. The account appears with **Syncing** and a percentage, then **In sync** once the import has caught up.
::::

![The Accounts tab under Email and Calendar, showing one connected Google account marked Default and In sync above the Connect Google account and Connect Microsoft account buttons](/help-assets/email-and-calendar/connect-your-google-account-1.png)

## What Relaticle asks Google for

- **Read your email**, so messages appear on your records.
- **Send email**, so what you write in Relaticle goes out from your address.
- **See and change your calendar events**, so meetings appear and your answer to an invitation reaches your calendar.

The first import covers the whole mailbox. It skips your drafts and the **Promotions**, **Social**, **Forums** and **Updates** categories. Contact form messages from the last 90 days of **Updates** still come in. New email and events keep arriving after that.

What your workspace sees of each email follows the mailbox's sharing level. A new workspace starts on **Participants only**. To share less, [change the level](/help/email-and-calendar/choose-who-sees-your-email) once the mailbox is connected. The change also applies to email it already synced.

## Manage a connected account

Click the account's row to open its settings, which have three tabs:

- **General** holds **Email sharing**, **Sync inbox**, **Sync sent**, **Hourly send limit** and **Daily send limit**.
- **Mailbox-only blocklist** hides email from addresses and domains in this mailbox alone.
- **Signatures** holds the signatures for email you send from this account.

The **Manage** menu at the end of the row has **Set as default**, **Reconnect** and **Disconnect account**. **Set as default** picks the account the composer sends from when you have more than one.

If the row shows **Reconnect needed**, Google stopped accepting the saved access. Click **Reconnect** in the **Manage** menu and allow access again.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Mailboxes per workspace | Your plan can cap them. At the cap, the buttons give way to "Mailbox limit reached" and an **Upgrade** button |
| Sending | **Hourly send limit** and **Daily send limit** per account. Left blank, they are {{ fact:email.default_hourly_limit }} an hour and {{ fact:email.default_daily_limit }} a day |
| Sending from sequences | A follow-up [sequence](/help/sequences/let-steps-run-without-a-person#when-email-goes-out) uses at most three quarters of a limit you type, so there is room for email you write yourself |
| Your mailbox | Relaticle never changes, labels or deletes messages at Google. On your calendar it changes only your own answer to an invitation |
| One workspace | The account belongs to the workspace you connected it in. To use it in another workspace, connect it there too |
| **Disconnect account** | Stops syncing, deletes the access Relaticle held, and removes the account's signatures and its mailbox-only blocklist. Relaticle also asks Google to revoke its approval, unless the same Google account is still connected in another workspace |
