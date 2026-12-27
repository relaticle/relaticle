---
title: Use your email with an AI assistant
description: Rela, the built-in AI assistant, and Claude or ChatGPT can read the email you can see, save drafts and send it. You approve or can cancel each send.
order: 9
updated: "2026-12-25"
related: [help/email-and-calendar/choose-who-sees-your-email, help/ai-assistant/connect-claude-or-chatgpt, help/ai-assistant/approve-what-the-assistant-changes, help/workspace/manage-members-and-roles]
---

Rela, the built-in AI assistant, reads, drafts and sends email from your connected mailbox, and nothing leaves until you click **Send email** on its card. Claude or ChatGPT get the same once you connect them with email access, and an email they send waits at least {{ fact:email.assistant_hold_minutes }} minutes so you can cancel it.

:::who
Sending: {{ fact:roles.can.email.agent_send }} Every role can read and save drafts.
:::

::::steps
1. Connect a mailbox under **Workspace Settings**, **Email and Calendar**.
2. Ask Rela, for example "what did Lena say about the Q4 rates?", "draft a reply that confirms Thursday" or "email Lena the new price list".
3. For a draft, check the card and click **Approve**. The draft goes into **Drafts** under **Emails**.
4. For a send, check the card: the mailbox, every recipient, the subject, the message and your signature. Click **Send email**, or **Don't send**.
5. After you send, "Email queued" appears with **Undo**. Then it is sent from your own mailbox as your send limits allow.
::::

**Undo** stays for {{ fact:email.undo_seconds }} seconds. For help with the first step, see [Connect your Google account](/help/email-and-calendar/connect-your-google-account).

Each email gets its own card and its own click. When Rela proposes an email together with other changes, approving the plan saves the other changes, and the email waits on its card for you. The keyboard shortcut never sends one. Sending a saved draft, cancelling, rescheduling and sending a failed email again work the same way.

## Connect Claude or ChatGPT with email access

1. If the assistant is already connected without email access, open **Access Tokens** from your avatar menu, find it under **AI Connectors** and click **Revoke**.
2. Add Relaticle to the assistant again, as [Connect Claude or ChatGPT to Relaticle](/help/ai-assistant/connect-claude-or-chatgpt) describes.
3. On the consent screen, pick the workspace and read what the assistant will be able to do. Your role sets the list: **Read the email you can see in this workspace**, **Save email drafts for you to review** and **Send email as you, after a hold you can cancel**.
4. Click **Authorize**.

A connector gets everything on that list. To give an assistant less, use an access token: tick **Read email**, **Draft email** or **Send email** when you create it, or click a token's **Permissions** icon to change them later.

When a connected assistant sends, you get a notification such as "Claude queued an email", naming the subject and the recipients. Click **Cancel send** there, or cancel it under **Emails**, **Outbox**. It goes out no sooner than {{ fact:email.assistant_hold_minutes }} minutes later, from a mailbox you connected yourself, never a teammate's.

## What the assistant can read

| Sharing level | What the assistant gets |
|---|---|
| Your own email | Everything, including BCC recipients, unless a blocklist hides it |
| **Full access** | The sender, the To and CC recipients, the subject, the message text and the names of attachments |
| **Subject line and participants** | The sender, the To recipients, the subject and the time |
| **Participants only** | The sender, the To recipients and the time |
| **Private** | Nothing, unless its owner shares the email with you by name |

Your own drafts and the email you have waiting to send appear too. A teammate's internal conversations stay hidden, and asking for the email of a protected or blocked company or person returns nothing for that record. When an email shows less than you need, [ask the teammate for more access](/help/email-and-calendar/request-access-to-an-email).

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Recipients | Up to {{ fact:mcp.email_max_recipients }} per email across To, CC and BCC |
| Message it writes | Up to {{ fact:email.assistant_max_body }} characters, as plain text or Markdown. No images and no attachments. Your default signature is added unless it leaves it out |
| Message it reads | Cut after {{ fact:email.assistant_body_limit }} characters, and the assistant is told. It never reads what is inside an attachment |
| Hold | At least {{ fact:email.assistant_hold_minutes }} minutes for Claude, ChatGPT or another connected assistant. Rela has none, because you approve each email on its card |
| Waiting emails | The assistants you connect share an allowance of {{ fact:mcp.email_max_due }} of your emails due in the next {{ fact:mcp.email_due_window_hours }} hours. Past that, the assistant is told to wait |
| Role changes | If you become a Viewer before a held email is due, it isn't sent |
| Turning it off | **Revoke** a connector, or delete the token. Email it still held isn't sent: it waits in **Outbox** under **Failed**, and **Retry** sends it as you. Unticking a token's **Send email** box also stops email it already queued: that email fails with a reason instead of sending |

Email text comes from outside senders, and an assistant acts on what it reads. Give sending only to an assistant you trust, and cancel anything you didn't ask for.
