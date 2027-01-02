---
title: Eine Aufgabe erstellen und zuweisen
description: Eine Aufgabe hält einen nächsten Schritt mit Status, Priorität, Fälligkeit und Zuständigen fest. Anlegen unter Aufgaben oder im Tab Aufgaben eines Eintrags.
order: 1
updated: "2026-12-25"
related: [help/tasks-and-notes/use-the-task-board, help/tasks-and-notes/take-notes-on-your-records, help/records/restore-deleted-records]
source: 2e77cbf16e09
---

Klicken Sie unter **Aufgaben** oder im Tab **Aufgaben** eines Eintrags auf **Erstellen**, geben Sie einen **Titel** ein, wählen Sie unter **Zuständige** ein oder mehrere Mitglieder und klicken Sie auf **Erstellen**. Jedes Mitglied, das Sie hinzufügen, wird in der App benachrichtigt, außer es hat das abgeschaltet oder sich selbst hinzugefügt.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Klicken Sie in der Seitenleiste auf **Aufgaben**, dann auf **Erstellen**. Auf der Seite eines Eintrags öffnen Sie den Tab **Aufgaben** und klicken dort auf **Erstellen**.
2. Geben Sie einen **Titel** ein. Er ist das einzige Pflichtfeld.
3. Setzen Sie **Status**, **Priorität** und **Fälligkeitsdatum**, wenn die Aufgabe sie braucht.
4. Wählen Sie unter **Zuständige** ein oder mehrere Mitglieder. Unter **Verknüpfungen** verknüpfen Sie die Unternehmen, Personen und Verkaufschancen, um die es geht.
5. Schreiben Sie die Details in **Beschreibung**. Tippen Sie `/`, um eine Überschrift, eine Liste, eine Checkliste oder ein Bild einzufügen.
6. Klicken Sie auf **Erstellen** oder auf **Erstellen & weiterer Eintrag**, um gleich die nächste anzulegen.
::::

## Die Felder

| Feld | Inhalt |
|---|---|
| **Titel** | Was zu tun ist. Das einzige Pflichtfeld |
| **Status** | Anfangs Zu erledigen, In Bearbeitung oder Erledigt. Standardmäßig sind das die Spalten des Boards |
| **Priorität** | Anfangs Niedrig, Mittel oder Hoch |
| **Fälligkeitsdatum** | Datum und Uhrzeit. Davon hängen das Überfällig-Abzeichen, die Reihenfolge unter **Start** und die tägliche Zusammenfassung ab |
| **Zuständige** | Beliebig viele Mitglieder dieses Arbeitsbereichs |
| **Verknüpfungen** | Die Unternehmen, Personen und Verkaufschancen, um die es in der Aufgabe geht |
| **Beschreibung** | Formatierter Text mit Checklisten und Bildern |

Jedes benutzerdefinierte Attribut, das Ihr Arbeitsbereich für Aufgaben anlegt, erscheint darunter.

## Eine Aufgabe bearbeiten, abschließen oder löschen

Klicken Sie in der Liste auf den Titel einer Aufgabe, ändern Sie, was nötig ist, und klicken Sie auf **Speichern**. Zum Abschließen setzen Sie **Status** auf **Erledigt**, ziehen die Karte im [Aufgaben-Board](/de/help/tasks-and-notes/use-the-task-board) nach **Erledigt** oder klicken unter **Start** daneben auf **Als erledigt markieren**. Zum Löschen haken Sie Aufgaben in der Liste an und wählen **Mehr**, **Ausgewählte löschen**. Im Board klicken Sie im Menü **Aktionen** einer Karte auf **Löschen**. Eine gelöschte Aufgabe lässt sich [wiederherstellen](/de/help/records/restore-deleted-records).

## Ihre Aufgaben finden

- **Start** zeigt einen Bereich **Aufgaben** mit bis zu {{ fact:tasks.home_max_items }} Ihrer offenen Aufgaben, die am frühesten fälligen zuerst. **Alle anzeigen** öffnet die Liste, gefiltert auf die Aufgaben, die Ihnen zugewiesen sind.
- Klicken Sie unter **Aufgaben** auf **Filter**, wählen Sie **Zuständige** und **ist eines von** und dann ein Mitglied. **Gruppieren** fasst die Zeilen nach **Status** oder **Priorität** zusammen.
- Die **Globale Suche** in der Seitenleiste findet eine Aufgabe über ihren Titel. Der Tab **Aufgaben** eines Eintrags hat eine eigene **Suche**.

## Benachrichtigungen

Öffnen Sie über Ihr Avatar-Menü **Einstellungen**, dann **Benachrichtigungen**.

- **Aufgabenzuweisungen** meldet Ihnen, wenn jemand anderes Sie zu einer Aufgabe hinzufügt. Die Spalte **App** ist anfangs an, **E-Mail** ist aus, bis Sie sie einschalten.
- Die **Tägliche Zusammenfassung** schickt Ihnen gegen {{ fact:tasks.digest_hour }} Uhr in Ihrer Zeitzone eine E-Mail mit Ihren offenen Aufgaben, die überfällig oder heute fällig sind. Sie ist anfangs an. Schalten Sie **Tägliche Zusammenfassung aktivieren** aus, um sie zu beenden. Jeder Arbeitsbereich schickt seine eigene, und nur wenn es etwas aufzulisten gibt.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Titel | Pflichtfeld |
| **Status** und **Priorität** | Systemattribute: Sie können ihre Optionen unter **Benutzerdefinierte Attribute** umbenennen und ergänzen, die Attribute aber nicht löschen und ihren Typ nicht ändern |
| **Erledigt** | Ein Status markiert eine Aufgabe als abgeschlossen, weil er im Abschnitt **Abgeschlossen** von **Status** steht. Erledigt lässt sich also frei umbenennen. **Start** und die tägliche Zusammenfassung behandeln Aufgaben in **Abgeschlossen** und **Abgebrochen** als erledigt. **Status** behält mindestens einen abgeschlossenen Status: Das Board, die Einstellungsseite und Rela, der integrierte KI-Assistent, lehnen es ab, den letzten zu löschen oder aus **Abgeschlossen** zu verschieben |
| Aufgaben aus einer [Sequenz](/de/help/sequences/work-through-the-steps) | Wenn Sie eine als erledigt markieren, wird ihr Schritt protokolliert. Endet die Sequenz oder geht sie ohne die Aufgabe weiter, verschwindet diese aus Ihren Listen. Gelöscht wird sie nicht |
| Bilder in **Beschreibung** | PNG, JPEG, GIF oder WebP, jeweils bis zu {{ fact:editor.max_image_size }} |
| Bereich unter **Start** | Zeigt bis zu {{ fact:tasks.home_max_items }} Aufgaben. **Alle anzeigen** listet den Rest |
| Zuweisungsmeldung | Nur neu hinzugefügte Mitglieder erhalten eine, und nur wenn **Aufgabenzuweisungen** für sie an ist. Wenn ein Fälligkeitsdatum näher rückt, meldet sich nur die Zusammenfassung |
| Tägliche Zusammenfassung | Geht nur an Mitglieder, die sich in den letzten {{ fact:tasks.digest_active_days }} Tagen angemeldet haben |
| Verknüpfungen | Eine Aufgabe verknüpft Unternehmen, Personen und Verkaufschancen. Es gibt keine Unteraufgaben und keine wiederkehrenden Aufgaben |
| Suche in der Liste | Die Liste **Aufgaben** hat kein Suchfeld. Nutzen Sie die **Globale Suche** oder **Filter** |
