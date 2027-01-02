---
title: Approve changes Rela proposes
description: Rela drafts every create, update or delete as a card, and nothing is saved until you approve it. Edit a value or leave one out first.
order: 2
updated: "2026-12-25"
related: [help/ai-assistant/ask-questions-about-your-data, help/getting-started/use-custom-attributes, help/email-and-calendar/use-your-email-with-an-ai-assistant]
---

Rela, the built-in AI assistant, never writes to your CRM on its own: every create, update or delete it drafts waits on a card in place of the message box. Nothing is saved until you click **Approve**, and you can edit a value or leave one out before you do.

:::who
{{ fact:roles.can.records.update }} Approving runs the change as you, with your role's permissions.
:::

::::steps
1. Ask Rela for a change, such as "create a follow-up task for Acme" or "move this opportunity to Negotiation".
2. Read the card. It lists each record with every value it sets, and an update shows the old value struck through beside the new one.
3. To correct a value, click the pencil beside it, change it and click **Save**.
4. To leave something out, hover a field, a line or a record and click its **×**. It stays on the card, struck through, and **Keep** brings it back.
5. Click **Approve**, or press `⌘↵`. Click **Discard** to write nothing.
::::

![A proposal card to create the task Send updated proposal to Figma, listing its title, linked company and opportunity, assignee, status, due date and priority, with Discard and Approve buttons](/help-assets/ai-assistant/approve-what-the-assistant-changes-1.png)

The button counts what it writes, such as **Approve 3 changes**, and a delete reads **Delete 2 tasks** in red. Rela can set any field you could set on the record's own form, your workspace's custom attributes included, and each one appears on the card.

## Batches and plans

"Add these five people from my meeting notes" arrives as one card listing all five. Leave out the ones you don't want and approve the rest. Deletes work the same way.

A request that needs several linked changes, such as a new company with a person and a task attached, arrives as one plan that you approve once. A record the plan creates and another step links to is marked **new**. Leave that record out and the steps that link to it go with it: the card names them, with **Keep** to bring them back.

## When someone changed the record meanwhile

If someone edits a field after Rela proposed changing it, the card says who changed it, to what, and when. Approving then takes a click, never the keyboard, and on a single update the button reads **Overwrite**. Leave that field out to keep their value (in a batch or plan, leave out that record), or discard the proposal. An edit to a field the proposal doesn't touch changes nothing.

If the edit lands while the card is open, your first click shows the change instead of approving it. Click again once you have read it.

## Emails and invitations

An email is approved on its own. Its card shows every recipient and the whole message, and its button reads **Send email**. A plan lists it as "Then email" and never sends it with the other steps: after you approve the plan, the email gets the card to itself. See [Use your email with an AI assistant](/help/email-and-calendar/use-your-email-with-an-ai-assistant).

Inviting someone to your workspace emails them too, so an invitation keeps its own **Send invitation** button.

Enrolling people in a [sequence](/help/sequences/enroll-people-in-a-sequence) that sends email by itself is approved on its own too.

## After you decide

The card leaves and the conversation keeps a receipt, such as **Applied 3 changes**, with one line per record that links to it. Anything you left out shows struck through. A discarded proposal leaves one grey line, and the most recent one offers **Propose again**.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Records in one card | {{ fact:chat.max_batch_size }} |
| Linked steps in one plan | {{ fact:chat.max_plan_steps }} |
| How long a card waits | {{ fact:chat.proposal_expiry_hours }} hours, or {{ fact:chat.setup_proposal_expiry_days }} days in the workspace setup chat. Then its line reads **expired**, and **Propose again** gets a fresh card |
| Keyboard approval | Not for deletes, emails, invitations or overwrites, which take a click |
| Chatting while a card waits | The card takes the message box's place, so approve or discard it first. You can't regenerate an answer whose card is pending |
| Linked records | Deleting a record never deletes the records linked to it |
| Custom attribute definitions | Creating and editing them from chat follows the **Custom attributes** page. {{ fact:roles.can.fields.manage }} |
