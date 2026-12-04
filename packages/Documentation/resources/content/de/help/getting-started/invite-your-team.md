---
title: Ihr Team einladen
description: Laden Sie Ihr Team per E-Mail ein, unter Einstellungen des Arbeitsbereichs, Mitglieder. Ein Durchgang teilt eine Rolle, und jeder erhält einen Beitrittslink.
order: 6
updated: "2026-12-04"
related: [help/workspace/manage-members-and-roles, help/getting-started/create-your-first-company, help/getting-started/find-anything-with-search-and-filters]
source: f0392210e3a7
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

Jede Einladung erscheint in der Liste **Mitglieder** als **Einladung ausstehend**, mit der verbleibenden Zeit bis zum Ablauf. Das Menü **Aktionen** ihrer Zeile bietet **Erneut senden**, was einen neuen Link schickt, und **Widerrufen**.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Adressen pro Durchgang | {{ fact:members.max_invites }}. Mehr wird mit „Sie können höchstens {{ fact:members.max_invites }} Mitglieder auf einmal einladen.“ abgelehnt |
| Senderate | Sobald Sie innerhalb von {{ fact:members.invite_window_seconds }} Sekunden {{ fact:members.invites_per_window }} Einladungen gesendet haben, werden weitere mit „Zu viele Einladungen gesendet“ abgelehnt, bis das Zeitfenster abgelaufen ist |
| Rolle | Eine Rolle für alle Adressen eines Durchgangs. Senden Sie für eine andere Rolle einen zweiten Durchgang |
| Einen Administrator einladen | {{ fact:roles.can.members.promote_admin }} Ein Administrator sieht unter **Einladen als** nur **Mitglied** und **Betrachter** |
| Ablauf | {{ fact:members.invitation_expiry_days }} Tage. Danach funktioniert der Link nicht mehr, und **Erneut senden** schickt einen neuen |
| Bestehende Mitglieder | Eine Adresse, die schon Mitglied oder bereits eingeladen ist, wird abgelehnt |
| Falsche Adresse | Klicken Sie auf **Widerrufen** und senden Sie eine neue Einladung. Mit einem widerrufenen Link kann niemand beitreten |
| Rolle später ändern | Siehe [Mitglieder und Rollen verwalten](/de/help/workspace/manage-members-and-roles) |
