---
title: Manage members and roles
description: Owners and admins invite people, change roles and remove members on the Members tab. Everyone but the owner is an Admin, Member or Viewer.
order: 1
updated: "2026-12-25"
related: [help/getting-started/invite-your-team, help/workspace/rename-or-delete-your-workspace]
---

Owners and admins invite people, change roles and remove members on the **Members** tab of **Workspace Settings**, inviting up to {{ fact:members.max_invites }} email addresses at a time. Only the owner can make someone an admin, change an admin's role or remove another admin.

:::who
{{ fact:roles.can.members.manage }}
:::

To invite people, follow the steps in [Invite your team](/help/getting-started/invite-your-team).

## The four roles

{{ fact:roles.matrix }}

Everyone except the owner holds one role: Admin, Member or Viewer. The owner is not a role you assign. Whoever owns the workspace carries an **Owner** badge in the list, has no role to change, and can't leave or be removed. Billing, renaming and deleting the workspace, and promoting someone to Admin stay with the owner.

## Invitations

An invitation appears at the top of the **Members** list at once, marked **Invite pending**, with the role it grants and the time it has left. It lasts {{ fact:members.invitation_expiry_days }} days, then reads **Invite expired**. The row's menu offers **Resend**, which sends a fresh email and restarts the time, and **Revoke**, which cancels it.

![The Members list showing an invited email marked Invite pending above the people who have joined](/help-assets/workspace/manage-members-and-roles-1.png)

## Change a role or remove someone

The menu at the end of a member's row offers **Change role**, which switches them between Admin, Member and Viewer, and **Remove**, which takes away their access. The records they created stay in the workspace. The people they own in a [sequence](/help/sequences/work-through-the-steps) are paused until someone reassigns or stops them. Search the list by name or email address to find someone in a long roster.

An admin can switch members and viewers between those two roles and remove them. Only the owner makes someone an Admin, changes an admin's role or removes another admin.

## Leave a workspace

Everyone except the owner can leave. Open **Workspace Settings**, stay on **General**, and click **Leave workspace** in the **Leave Workspace** section at the bottom. An admin can also use **Leave** in the menu on their own row of **Members**. On **General**, admins, members and viewers see the workspace name, URL and logo but can't change them.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Invitations | [Invite your team](/help/getting-started/invite-your-team#limits-and-what-it-cant-do) lists the limits on sending them |
| Owner | Can't be removed, can't leave and has no role to change |
