---
title: Mitglieder und Rollen verwalten
description: Inhaber und Administratoren verwalten Einladungen, Rollen und Mitglieder unter Mitglieder. Jeder außer dem Inhaber ist Administrator, Mitglied oder Betrachter.
order: 1
updated: "2026-12-06"
related: [help/getting-started/invite-your-team, help/workspace/rename-or-delete-your-workspace]
source: 972d10c56a05
---

Inhaber und Administratoren laden Mitglieder ein, ändern Rollen und entfernen Mitglieder im Tab **Mitglieder** der **Einstellungen des Arbeitsbereichs**, mit bis zu {{ fact:members.max_invites }} E-Mail-Adressen auf einmal. Nur der Inhaber kann jemanden zum Administrator machen, die Rolle eines Administrators ändern oder einen anderen Administrator entfernen.

:::who
{{ fact:roles.can.members.manage }}
:::

::::steps
1. Klicken Sie oben in der Seitenleiste auf den Namen Ihres Arbeitsbereichs, dann auf **Einstellungen des Arbeitsbereichs** und den Tab **Mitglieder**.
2. Klicken Sie auf **Mitglieder einladen**.
3. Fügen Sie die Adressen in **E-Mail-Adressen** ein, getrennt durch Komma, Leerzeichen oder Zeilenumbruch.
4. Wählen Sie unter **Einladen als** die Rolle, mit der alle beitreten. **Rollen vergleichen** daneben öffnet die Tabelle unten.
5. Klicken Sie auf **Einladungen senden**.
::::

## Die vier Rollen

{{ fact:roles.matrix }}

Jeder außer dem Inhaber hat genau eine Rolle: Administrator, Mitglied oder Betrachter. Inhaber ist keine Rolle, die Sie vergeben. Wem der Arbeitsbereich gehört, trägt in der Liste das Abzeichen **Inhaber**, hat keine Rolle, die sich ändern lässt, und kann weder austreten noch entfernt werden. Abrechnung, Umbenennen und Löschen des Arbeitsbereichs sowie das Ernennen von Administratoren bleiben beim Inhaber.

## Einladungen

Eine Einladung erscheint sofort oben in der Liste **Mitglieder**, markiert mit **Einladung ausstehend**, mit der Rolle, die sie vergibt, und der verbleibenden Zeit. Sie gilt {{ fact:members.invitation_expiry_days }} Tage und zeigt danach **Einladung abgelaufen**. Das Menü der Zeile bietet **Erneut senden**, das eine neue E-Mail schickt und die Gültigkeit neu startet, und **Widerrufen**, das die Einladung zurückzieht.

![Die Liste Mitglieder mit einer eingeladenen E-Mail-Adresse, markiert als Einladung ausstehend, über den Mitgliedern, die schon beigetreten sind](/help-assets/workspace/manage-members-and-roles-1.png)

## Eine Rolle ändern oder jemanden entfernen

Das Menü am Ende der Zeile eines Mitglieds bietet **Rolle ändern**, das zwischen Administrator, Mitglied und Betrachter wechselt, und **Entfernen**, das den Zugang entzieht. Die Einträge, die die Person angelegt hat, bleiben im Arbeitsbereich. Suchen Sie in der Liste nach Name oder E-Mail-Adresse, um jemanden in einer langen Liste zu finden.

Ein Administrator kann die Rolle von Mitgliedern und Betrachtern zwischen diesen beiden ändern und sie entfernen. Nur der Inhaber macht jemanden zum Administrator, ändert die Rolle eines Administrators oder entfernt einen anderen Administrator.

## Einen Arbeitsbereich verlassen

Jeder außer dem Inhaber kann austreten. Öffnen Sie **Einstellungen des Arbeitsbereichs**, bleiben Sie auf **Allgemein** und klicken Sie im Abschnitt **Arbeitsbereich verlassen** ganz unten auf **Arbeitsbereich verlassen**. Ein Administrator kann auch **Verlassen** im Menü seiner eigenen Zeile unter **Mitglieder** nutzen. Auf **Allgemein** sehen Administratoren, Mitglieder und Betrachter Name, URL und Logo des Arbeitsbereichs, können sie aber nicht ändern.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Adressen pro Einladung | Bis zu {{ fact:members.max_invites }}. Bei mehr erscheint „Sie können höchstens {{ fact:members.max_invites }} Mitglieder auf einmal einladen.“ |
| Einladungen pro Person | {{ fact:members.invites_per_window }} alle {{ fact:members.invite_window_seconds }} Sekunden und {{ fact:members.sender_invites_per_hour }} pro Stunde über alle Arbeitsbereiche. Wird das Limit überschritten, erscheint „Zu viele Einladungen gesendet“ mit der Wartezeit |
| Einladungen pro Arbeitsbereich | {{ fact:members.workspace_invites_per_hour }} pro Stunde und {{ fact:members.workspace_invites_per_day }} pro Tag, von allen Absendern zusammen |
| Gültigkeit einer Einladung | {{ fact:members.invitation_expiry_days }} Tage |
| Wiederholte Einladungen | Eine Adresse mit einer nicht abgelaufenen Einladung oder schon im Arbeitsbereich wird abgelehnt |
| Arbeitsbereich mit geplanter Löschung | Keine Einladungen, bis die Löschung abgebrochen ist |
| Inhaber | Kann nicht entfernt werden, nicht austreten und hat keine Rolle, die sich ändern lässt |
