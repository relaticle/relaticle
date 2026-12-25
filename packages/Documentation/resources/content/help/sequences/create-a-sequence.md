---
title: Create a sequence
description: Add follow-up steps, write the emails, set the waits and publish. Start from scratch or a ready-made sequence, and copy or archive it later.
order: 1
updated: "2026-12-25"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/sequences/share-a-sequence]
---

Click **Sequences** in the sidebar, then **New sequence**, add your steps and publish them. Nothing starts until you [enroll a record](/help/sequences/enroll-people-in-a-sequence).

:::who
{{ fact:roles.can.records.create }}
:::

For example, a sequence reminds you to email a recap on the day of a demo, to call two days later, and to close the loop after that. If the person replies, it stops there.

## Build and publish it

::::steps
1. Click **Sequences** in the sidebar, then **New sequence**. Enter a **Name**, such as "Follow up after a demo".
2. Click **Add step to sequence** and pick a step.
3. Give the step a title. An email step also has a **Subject** and a **Message**.
4. Set the wait before each step in calendar days or business days. The line above step 1 says when it starts, such as **right away**.
5. Click **Publish** at the top of the page.
6. Click **Turn on**. The sequence now takes new enrollments, and the button changes to **Enroll**.
::::

![A sequence in the editor. Step 1 starts right away and is an email reminder with a subject and a message, followed by a wait and a task to call the person](/help-assets/sequences/create-a-sequence-1.png)

While you have no sequence yet, the page also offers three ready-made ones: **After a demo**, **Quote follow-up** and **Quiet customer**. Click one to open it as a draft, then change what you like.

**Preview** shows the steps without the editing controls.

## Write an email

The buttons under the message format the text and add links, lists, an **Image** or a **File**.

Click **Insert variable**, or type two opening braces, to add a value such as the person's first name. Relaticle fills it in for each person. Then click the variable in the text and enter a word under **If empty, use**, such as "there" for a missing first name. Without it, an empty value holds the step.

If your workspace has email templates, **Insert a template** copies one into the step. Changing the template later doesn't change the step.

Later emails show **Same conversation** in place of a subject, because they answer the first one. You can change that under [What every email carries](/help/sequences/let-steps-run-without-a-person#what-every-email-carries).

## Let AI write a part of the email

AI can write one sentence or one paragraph that differs for each person, such as a line about what their company does.

::::steps
1. Click the place in the message where the text belongs, then click **AI** under the message.
2. Under **What should AI write?**, enter an instruction, such as "One sentence about what their company does".
3. Choose **One sentence** or **One paragraph**, then click **Insert**. The instruction now stands in the message.
::::

To change the instruction, click it in the message, edit it and click **Update**.

Relaticle writes the text once for each person, within a few minutes after the step is due. Until then, **Preview** and the enroll window show the instruction.

AI reads the names and fields of the person, their company and the enrolled opportunity. It leaves out email, phone and rich editor fields, and links to other records. It doesn't read notes or emails. If the record doesn't say enough, the step is [held](/help/sequences/work-through-the-steps#when-a-run-needs-you).

AI can get a fact wrong, so a person reads every text before the email leaves. You can use one in an **Email reminder** or a **Draft for review**. A step set to **Send automatically** can't be published with one.

On Relaticle Cloud, each text uses [1 AI credit](/help/ai-assistant/ai-credits-and-limits#what-an-ai-text-in-a-sequence-costs) for each person.

## Change it later

Relaticle saves each change to the draft by itself. New enrollments use the published version until you click **Publish** again.

An unfinished step, such as one without a title, holds back the whole draft. The top of the page then says **Not saved** and the reason. Finish the step and everything saves.

To drop changes you have not published, click the status next to **Preview**, then **Discard changes**. The draft goes back to the published version. You can't undo this.

## The steps

| Step | What happens on its day |
|---|---|
| **Email reminder** | A task to send the email you wrote. Relaticle doesn't send it |
| **Task** | A task for a person, such as a call, a LinkedIn message or a quote |
| **Note** | Relaticle adds a note to the record |
| **Record change** | Relaticle sets or clears fields on the record |

An email step can do more than remind you. Under **When due**, choose **Draft for review** or **Send automatically**. Both of these, and the **Note** and **Record change** steps, wait until an owner or admin activates them. See [Let steps run without a person](/help/sequences/let-steps-run-without-a-person).

A task goes to the **Enrollment owner** unless the step names another member. **If overdue** decides what happens when nobody answers a step in time:

- **Close it at the next step** is the default. The step closes when the next one is due. The last step closes {{ fact:sequences.listen_days }} days after its date. Before a **Note**, a **Record change** or an email set to **Send automatically**, the choice reads **Wait until it is done**, and the step stays open until you answer it.
- **Ask me** keeps the step open until you answer it or skip it.
- **Required** keeps it open and can't be skipped.

## Edit a sequence with Rela

Open a sequence, click **Ask Rela** and say what to change, such as "make the first email shorter" or "wait three business days before the call". Rela, the built-in AI assistant, knows which sequence is open and shows the change on a card, with the old text and the new.

Click **Save** on the card. The open page updates by itself and marks each changed step with **Just changed**.

Relaticle saves what you typed before your message goes out. If you change the sequence while the card waits, the card is out of date and can't be saved. Ask Rela again.

## Find, copy or retire a sequence

On **Sequences**, use **Sort**, **Group** and the filters to find one. Click its star to keep it in your sidebar. The menu on each sequence holds the rest:

- **Name and description** changes both.
- **Duplicate** makes a draft with the same steps and settings. The copy is off, with nobody in it, no activation and no allowed mailboxes.
- **Archive** turns the sequence off and takes it off the list. If people are still in it, you choose whether they stop or go on. To bring it back, set **Status** to **Archived** and click **Restore**. It stays off until you click **Turn on**.
- **Delete** appears only for a sequence that was never published. You can't undo it.

To stop new people without archiving, click the status next to **Preview** and turn off **New enrollments**.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Steps | Up to {{ fact:sequences.max_steps }} in one sequence |
| Wait | 0 to {{ fact:sequences.max_wait_days }} days before a step |
| Business days | Leave out Saturday and Sunday. Public holidays count as business days |
| Active days and hours | Monday to Friday, 09:00 to 17:00 in your time zone to start with. Change them in **Settings**, under **Schedule** |
| Files | Up to {{ fact:sequences.max_files }} in one email, each up to {{ fact:email.max_attachment_size }} and all together up to {{ fact:email.max_attachments_total }}. A Microsoft mailbox [allows less](/help/email-and-calendar/connect-your-microsoft-account#limits-and-what-it-cant-do) |
| AI texts | Up to {{ fact:sequences.max_prompts }} in one email, never in the subject. A self-hosted install needs a [Claude or GPT key, or a model in Ollama](/developers/self-hosting#environment-variables) |
| Images | JPG, PNG, GIF or WebP |
| Rela | Writes the text of an email and can't add files or images |
| Plan | On Relaticle Cloud, a paid plan. The [trial](/help/workspace/billing-and-plans) doesn't include sequences |
| When the plan ends | Nothing new starts and nothing is sent. You can still read your sequences and stop the people in them |
| Roles | Viewers can read a sequence and can't change it or enroll anyone |
