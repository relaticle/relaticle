---
title: Manage your profile
description: Open Settings in the menu behind your avatar to change your name, email, photo, language, password and sign-in methods, in every workspace.
order: 4
updated: "2026-12-24"
related: [help/workspace/manage-members-and-roles, help/tasks-and-notes/work-with-tasks]
---

Open **Settings** in the menu behind your avatar to change your name, email, photo, timezone, language, password and sign-in methods. These settings belong to you, not to a workspace, so they follow you into every workspace you join.

::::steps
1. Click your avatar in the top-right corner, then **Settings**. The **Profile** tab opens.
2. Change **Photo**, **Name**, **Email**, **Timezone** or **Language**.
3. Click **Save**.
::::

## Profile information

Crop a new photo in the editor, or click **Remove photo** to go back to your initials. A new email asks you to confirm your identity, then sends a verification link to the new address. The change applies once you open that link.

**Timezone** decides how every date and time in the app reads for you, and each member keeps their own. **Language** sets the language of the app, your emails and your notifications.

**Appearance**, a tab beside **Profile**, picks a light, dark or system **Theme** and an **Accent color** for the browser you are using.

## Password

On the **Security** tab, type a **New Password**, confirm it, then click **Save** and confirm your identity. An account that signs in only with Google or Microsoft shows **Set Password** in the same place. Changing or resetting your password signs out your other devices. After a reset, Relaticle emails you the other ways to sign in to your account.

## Passkeys

A passkey signs you in with Face ID, Touch ID or your device's screen lock instead of a password. **Passkeys** lists yours, when each was added and when it was last used.

**Add passkey** confirms it's you, then hands over to your browser or password manager to create the key. Relaticle names it after the authenticator it recognises, and **Rename** labels it by device instead. **Remove** takes a passkey off your account, but not your last way to sign in. Add another passkey, set a password or connect Google or Microsoft first.

Next time you sign in, enter your email and continue, and the passkey prompt appears on its own.

## Sign-in accounts

**Sign-in accounts** lists the Google and Microsoft accounts that open your Relaticle account. **Add Google sign-in** and **Add Microsoft sign-in** confirm it's you, then let you choose an account. You can connect several, such as a personal and a work Google account.

Changing your email doesn't change these accounts. If your new address has its own Google account, connect it here before you sign in with it. **Disconnect** stops an account from signing you in, but your last way to sign in stays. Relaticle emails you each time an account is connected or disconnected.

These accounts only sign you in. To sync a mailbox, [connect your Google account](/help/email-and-calendar/connect-your-google-account) under **Workspace Settings**.

If you can't use your Google or Microsoft account any more, enter your email on the sign-in page and choose **Reset your password**.

## Confirming it's you

Sensitive changes ask you to confirm your identity with a passkey, your password, or Google or Microsoft if that is how you sign in. With a password or a provider, you also enter an authenticator code when two-factor authentication is on.

## Two-factor authentication

Under **Two-factor authentication**, click **Turn on**, confirm your identity, scan the code with your authenticator app and enter its six-digit code. Save your recovery codes before you close the dialog.

Signing in with a passkey counts as two-factor authentication. While it is on, signing in with a password, Google or Microsoft also asks for an authenticator code, and a recovery code replaces it when you can't reach the app.

## Browser sessions

**Browser Sessions** lists the devices and browsers you're signed in on, with their last activity. **Log Out Other Browser Sessions** signs out every one except the device you're using. If you forgot to sign out on a shared machine, run it from another device.

On a self-hosted install that keeps sessions in Redis, it can't end other sessions. Each one ends after two hours idle, the default session lifetime, so change your password to sign a device out at once.

## Notifications

The **Notifications** tab turns the daily digest of due and overdue tasks on or off, and picks app or email alerts for task assignments, email access requests and shared emails. [Create and assign a task](/help/tasks-and-notes/work-with-tasks) covers the task alerts.

## Delete your account

To request account deletion, email [privacy@relaticle.com](mailto:privacy@relaticle.com) or [contact us](/contact). For a self-hosted install, contact the person who manages it.

When **Delete Account** appears at the bottom of **Profile**, you can schedule the deletion yourself. Type your account email, confirm your identity, and the deletion is scheduled {{ fact:deletion.grace_days }} days out. Sign in during that time and choose **Keep my account** to cancel it.

After the grace period your account is removed for good, with every workspace you own and its records. Records you added to other people's workspaces stay.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Name | Can't contain a web link. A plain domain such as `acme.com` is fine |
| New email | Applies only after you open the verification link sent to it |
| Last sign-in method | Can't be removed. Add a passkey, set a password or connect Google or Microsoft first |
| **Delete Account** | Appears only where the install turns it on. Otherwise email or contact us |
| Workspaces you own with other members | Block account deletion until you remove the members or delete those workspaces |
| Workspace on a plan billed by Relaticle | Blocks account deletion until we end the plan |
| Deletion grace period | {{ fact:deletion.grace_days }} days |
