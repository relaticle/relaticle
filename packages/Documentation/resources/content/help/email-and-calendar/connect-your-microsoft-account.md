---
title: Connect your Microsoft account
description: Click Connect Microsoft account under Workspace Settings, then Email and Calendar, and your Outlook mail and calendar sync onto your records.
order: 2
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-google-account, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/see-meetings-and-link-them-to-records]
---

Open **Workspace Settings**, then **Email and Calendar**, and click **Connect Microsoft account**. Sign in at Microsoft and accept the access it lists, and Relaticle imports that Outlook or Microsoft 365 mailbox and its calendar in the background.

::::steps
1. Click the workspace name at the top of the sidebar and choose **Workspace Settings**.
2. Open the **Email and Calendar** tab. It opens on **Accounts**.
3. Click **Connect Microsoft account**. The **Emails** page, a record's **Emails** tab and the **Meetings** panel on **Home** show the same button until a mailbox is connected.
4. Sign in at Microsoft and accept the access it lists.
5. Microsoft sends you back to Relaticle. The account appears with **Syncing** and a percentage, then **In sync** once the import has caught up.
::::

![The Accounts tab under Email and Calendar, showing one connected Microsoft account marked Default and In sync above the Connect Google account and Connect Microsoft account buttons](/help-assets/email-and-calendar/connect-your-microsoft-account-1.png)

On a self-hosted install, the button appears once the Microsoft client is configured. The [Self-Hosting Guide](/developers/self-hosting) lists the settings.

## What Relaticle asks Microsoft for

- **Read your mail**, so messages appear on your records.
- **Send mail as you**, so what you write in Relaticle goes out from your address.
- **Read and update your calendar**, so meetings appear and your answer to an invitation reaches your calendar.
- **Read your profile**, so Relaticle knows which address it connected.
- **Keep this access**, so syncing continues while you are signed out of Microsoft.

## Which folders sync

Every mail folder syncs, including folders inside your Inbox and folders a rule moves mail into. Relaticle leaves out **Drafts**, **Junk Email**, **Deleted Items**, **Outbox**, **Clutter**, **Conversation History** and **Sync Issues**, along with any folder inside them.

What your workspace sees of each email follows the mailbox's sharing level, which starts on **Participants only** in a new workspace. To share less, [change the level](/help/email-and-calendar/choose-who-sees-your-email) once the mailbox is connected. The change also applies to email it already synced.

A Microsoft account has the same settings and **Manage** menu as a Google account. See [Manage a connected account](/help/email-and-calendar/connect-your-google-account#manage-a-connected-account).

## If Microsoft asks for admin approval

Some organizations let only an administrator approve a new app. Ask your Microsoft 365 administrator to approve Relaticle, then connect again. If the row later shows **Reconnect needed**, click **Reconnect** in the **Manage** menu and accept the access again.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Mailboxes per workspace | Your plan can cap them. At the cap, the buttons give way to "Mailbox limit reached" and an **Upgrade** button |
| Attachments you send | Each file under {{ fact:email.microsoft_max_attachment_size }}, and a smaller total the longer the message is. A larger email is refused when you send it |
| Sending | **Hourly send limit** and **Daily send limit** per account. Left blank, they are {{ fact:email.default_hourly_limit }} an hour and {{ fact:email.default_daily_limit }} a day |
| Sending from sequences | A follow-up [sequence](/help/sequences/let-steps-run-without-a-person#when-email-goes-out) uses at most three quarters of a limit you type, so there is room for email you write yourself |
| Your mailbox | Relaticle never changes, moves or deletes messages at Microsoft. On your calendar it changes only your own answer to an invitation |
| One workspace | The account belongs to the workspace you connected it in. To use it in another workspace, connect it there too |
| **Disconnect account** | Stops syncing and deletes the access Relaticle held. Microsoft still lists Relaticle among the apps you approved, so remove it in your Microsoft account settings to end that approval |
