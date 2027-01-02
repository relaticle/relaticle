---
title: Rename, create, or delete a workspace
description: The owner renames a workspace and deletes it, with a grace period to cancel. Create Workspace starts a separate workspace with its own records.
order: 2
updated: "2026-12-25"
related: [help/workspace/manage-members-and-roles, help/workspace/billing-and-plans, help/records/export-your-data]
---

The owner renames a workspace under **Workspace Settings**, **General**, and deletes it there with {{ fact:deletion.grace_days }} days to cancel, except a personal workspace or one on a plan billed by Relaticle. **Create Workspace**, in the menu under its name, starts another with its own records, members and plan, up to {{ fact:workspaces.max_owned }} that you own.

## Rename it

:::who
{{ fact:roles.can.workspace.manage }}
:::

::::steps
1. Click your workspace name at the top of the sidebar, then **Workspace Settings**. The **General** tab opens.
2. Change **Workspace Name**, **Workspace Slug** or both. The slug takes only lowercase letters, numbers and hyphens.
3. Click **Save**.
::::

![The Workspace Name section with the Workspace Name and Workspace Slug fields, the slug's URL prefix and its format hint](/help-assets/workspace/rename-or-delete-your-workspace-1.png)

The slug is the part of every workspace URL after the domain. Old links and bookmarks stop working once you change it, so share the new address.

When your plan includes sequences, owners and admins also find **Postal address** on this tab. It stands under every email a [sequence](/help/sequences/let-steps-run-without-a-person#what-every-email-carries) sends.

## Create another workspace

::::steps
1. Click your workspace name at the top of the sidebar, then **Create Workspace**.
2. Enter a **Company name** and a **Workspace handle**, which becomes the slug, then click **Continue**.
3. If a mailbox step appears, connect one or skip it. Then pick what you'll use Relaticle for, invite your team if you want to, and click **Get started**.
::::

Records, custom attributes, members and plans stay in the workspace they belong to. Your own profile and sign-in settings are the same in every workspace. The menu under the workspace name lists every workspace you belong to, and clicking one switches to it.

## Delete it

:::who
{{ fact:roles.can.workspace.manage }}
:::

::::steps
1. On **Workspace Settings**, **General**, scroll to the **Delete Workspace** section and click **Delete Workspace**.
2. Click **Delete Workspace** again in the dialog. The section then shows the deletion date and a **Cancel Deletion** button.
::::

After {{ fact:deletion.grace_days }} days the workspace, its records and its custom attributes are removed for good, so [export your records](/help/records/export-your-data) first if you want to keep them. Scheduling the deletion also revokes every pending invitation, and on Relaticle Cloud it cancels the subscription at the end of the paid period.

**Cancel Deletion**, then **Confirm**, keeps the workspace and all its data. On Relaticle Cloud it doesn't restart the cancelled subscription. While the paid period runs, choose **Keep** with the plan's name on the **Billing** page. Once it has ended, subscribe again.

You can't delete your original personal workspace from this page. It is deleted with your account.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Who | Only the owner renames or deletes a workspace, and only the owner sees **Delete Workspace** |
| Personal workspace | The first workspace you created can't be deleted here, so the section doesn't appear on it |
| Plan billed by Relaticle | The workspace can't be deleted until we end the plan |
| Grace period | {{ fact:deletion.grace_days }} days, then the deletion can't be undone |
| Workspaces you own | Up to {{ fact:workspaces.max_owned }}. **Create Workspace** then shows "Workspace limit reached" |
| Name | Can't contain a web link. A plain domain such as `acme.com` is fine |
| Slug | Lowercase letters, numbers and hyphens, not taken by another workspace and not a reserved word |
| Invitations | None can be sent while a deletion is scheduled |
