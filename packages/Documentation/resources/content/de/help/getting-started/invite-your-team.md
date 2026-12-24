---
title: Ihr Team einladen
description: Laden Sie Ihr Team unter Einstellungen des Arbeitsbereichs, Mitglieder per E-Mail ein. Alle erhalten dieselbe Rolle und einen eigenen Beitrittslink.
order: 6
updated: "2026-12-24"
related: [help/workspace/manage-members-and-roles, help/getting-started/create-your-first-company, help/getting-started/find-anything-with-search-and-filters]
source: 9d36257fa00f
---

Eine Einladung schickt jemandem per E-Mail einen {{ fact:members.invitation_expiry_days }} Tage gültigen Link zum Beitritt zu Ihrem Arbeitsbereich. Klicken Sie in den **Einstellungen des Arbeitsbereichs** unter **Mitglieder** auf **Mitglieder einladen**, geben Sie bis zu {{ fact:members.max_invites }} E-Mail-Adressen ein, wählen Sie unter **Einladen als** eine Rolle und klicken Sie auf **Einladungen senden**.

:::who
{{ fact:roles.can.members.manage }}
:::

::::steps
1. Klicken Sie oben in der Seitenleiste auf den Namen Ihres Arbeitsbereichs, dann auf **Einstellungen des Arbeitsbereichs** und den Tab **Mitglieder**. **Mitglieder einladen** unten in der Seitenleiste öffnet denselben Dialog.
2. Klicken Sie auf **Mitglieder einladen**.
3. Geben Sie die Adressen in **E-Mail-Adressen** ein, getrennt durch Komma, Leerzeichen oder Zeilenumbruch.
4. Wählen Sie unter **Einladen als** eine Rolle. Voreingestellt ist **Mitglied**, und **Rollen vergleichen** zeigt, was jede Rolle darf. Alle in diesem Durchgang treten mit dieser Rolle bei.
5. Klicken Sie auf **Einladungen senden**.
::::

![Der Dialog Invite workspace members mit zwei Adressen in Email addresses und Member unter Invite as](/help-assets/getting-started/invite-your-team-1.png)

Jede Einladung erscheint danach in der Liste **Mitglieder** als **Einladung ausstehend**. [Einladungen](/de/help/workspace/manage-members-and-roles#einladungen) erklärt, wie Sie eine erneut senden oder widerrufen.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Adressen pro Durchgang | {{ fact:members.max_invites }}. Mehr wird mit „Sie können höchstens {{ fact:members.max_invites }} Mitglieder auf einmal einladen.“ abgelehnt |
| Einladungen pro Person | {{ fact:members.invites_per_window }} alle {{ fact:members.invite_window_seconds }} Sekunden und {{ fact:members.sender_invites_per_hour }} pro Stunde über alle Arbeitsbereiche. Wird das Limit überschritten, erscheint „Zu viele Einladungen gesendet“ mit der Wartezeit |
| Einladungen pro Arbeitsbereich | {{ fact:members.workspace_invites_per_hour }} pro Stunde und {{ fact:members.workspace_invites_per_day }} pro Tag, von allen Absendern zusammen |
| Rolle | Eine Rolle für alle Adressen eines Durchgangs. Senden Sie für eine andere Rolle einen zweiten Durchgang |
| Einen Administrator einladen | {{ fact:roles.can.members.promote_admin }} Ein Administrator sieht unter **Einladen als** nur **Mitglied** und **Betrachter** |
| Ablauf | {{ fact:members.invitation_expiry_days }} Tage. Danach funktioniert der Link nicht mehr, und **Erneut senden** schickt einen neuen |
| Wiederholte Einladungen | Eine Adresse mit einer nicht abgelaufenen Einladung oder schon im Arbeitsbereich wird abgelehnt |
| Arbeitsbereich mit geplanter Löschung | Keine Einladungen, bis die Löschung abgebrochen ist |
| Weblink in einem Namen | Keine Einladungen, solange der Name des Arbeitsbereichs oder der einladenden Person einen Weblink enthält. Eine einfache Domain wie `acme.com` ist erlaubt |
| Falsche Adresse | Klicken Sie auf **Widerrufen** und senden Sie eine neue Einladung. Mit einem widerrufenen Link kann niemand beitreten |
| Rolle später ändern | Siehe [Mitglieder und Rollen verwalten](/de/help/workspace/manage-members-and-roles) |
