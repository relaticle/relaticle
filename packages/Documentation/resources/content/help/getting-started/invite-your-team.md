---
title: Invite your team
description: Invite people to your workspace by email from Workspace Settings, Members. Each batch shares one role, and each person gets a link to join.
order: 6
updated: "2026-12-24"
related: [help/workspace/manage-members-and-roles, help/getting-started/create-your-first-company, help/getting-started/find-anything-with-search-and-filters]
---

An invitation emails someone a link, valid for {{ fact:members.invitation_expiry_days }} days, to join your workspace. In **Workspace Settings**, **Members**, click **Invite workspace members**, enter up to {{ fact:members.max_invites }} email addresses, choose a role under **Invite as** and click **Send invitations**.

:::who
{{ fact:roles.can.members.manage }}
:::

::::steps
1. Click your workspace name at the top of the sidebar, then **Workspace Settings**, then the **Members** tab. **Invite teammates** at the bottom of the sidebar opens the same dialog.
2. Click **Invite workspace members**.
3. Type the addresses into **Email addresses**, separated by a comma, a space or a new line.
4. Choose a role under **Invite as**. It starts on **Member**, and **Compare roles** shows what each role can do. Everyone in this batch joins with that role.
5. Click **Send invitations**.
::::

![The Invite workspace members dialog with two addresses in Email addresses and Member chosen under Invite as](/help-assets/getting-started/invite-your-team-1.png)

Each invitation then appears in the **Members** list as **Invite pending**. [Invitations](/help/workspace/manage-members-and-roles#invitations) covers resending and revoking one.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Addresses per batch | {{ fact:members.max_invites }}. More is refused with "You can invite up to {{ fact:members.max_invites }} people at a time." |
| Invitations per person | {{ fact:members.invites_per_window }} every {{ fact:members.invite_window_seconds }} seconds, and {{ fact:members.sender_invites_per_hour }} an hour across workspaces. More shows "Too many invitations sent" with the time to wait |
| Invitations per workspace | {{ fact:members.workspace_invites_per_hour }} an hour and {{ fact:members.workspace_invites_per_day }} a day, from all senders together |
| Role | One role for every address in a batch. Send a second batch for another role |
| Inviting an admin | {{ fact:roles.can.members.promote_admin }} An admin sees only **Member** and **Viewer** under **Invite as** |
| Expiry | {{ fact:members.invitation_expiry_days }} days. After that the link no longer works, and **Resend** sends a new one |
| Repeat invitations | An address with an unexpired invitation, or already in the workspace, is refused |
| Workspace scheduled for deletion | No invitations until the deletion is cancelled |
| Web link in a name | No invitations while the workspace name or the inviter's name contains a web link. A plain domain such as `acme.com` is fine |
| Wrong address | **Revoke** the invitation and send a new one. A revoked link can't be used to join |
| Changing a role later | See [Manage members and roles](/help/workspace/manage-members-and-roles) |
