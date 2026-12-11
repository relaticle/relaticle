---
title: Das Aufgaben-Board nutzen
description: Das Board zeigt anfangs je Aufgabe eine Karte und je Status eine Spalte. Ziehen in eine andere Spalte oder Verschieben nach ändert den Status.
order: 2
updated: "2026-12-11"
related: [help/tasks-and-notes/work-with-tasks, help/custom-attributes/edit-the-options-in-a-select-field, help/records/restore-deleted-records]
source: 73154267c8e5
---

Das Aufgaben-Board beginnt mit einer Spalte pro **Status**, und wenn Sie eine Karte in eine andere Spalte ziehen, ändert sich der Status der Aufgabe. Zum Öffnen klicken Sie in der Seitenleiste auf **Aufgaben** und wählen im Ansichtswechsler **Board**.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Klicken Sie in der Seitenleiste auf **Aufgaben**, öffnen Sie den Ansichtswechsler, der **Alle Aufgaben** zeigt, und wählen Sie **Board**.
2. Ziehen Sie eine Karte in eine andere Spalte. Oder klicken Sie auf die Schaltfläche **Aktionen** der Karte (drei Punkte), dann auf **Verschieben nach** und einen Status. Die Änderung wird sofort gespeichert.
3. Um eine Aufgabe in einem Status anzulegen, klicken Sie in dieser Spalte auf das Plus, **Aufgabe hinzufügen**. **Erstellen** oben auf der Seite beginnt in der ersten sichtbaren Spalte.
4. Um zu sehen, wer was übernimmt, klicken Sie auf **Ansichtseinstellungen**, dann auf **Swimlanes**, und wählen **Zuständig**.
::::

![Das Aufgaben-Board mit den Spalten To do, In progress und Done, Karten mit Prioritätsflaggen, Fälligkeitsabzeichen und Avataren der Zuständigen](/help-assets/tasks-and-notes/use-the-task-board-1.png)

## Eine Karte lesen

Eine Karte zeigt den Titel der Aufgabe, den Anfang ihrer Beschreibung, den Fortschritt der Checkliste, ein Flaggenabzeichen für **Priorität**, ein Abzeichen für **Fälligkeitsdatum** und die Avatare der Zuständigen. Das Datumsabzeichen lautet „Heute fällig“ oder „Morgen fällig“, zeigt ein späteres Datum unverändert und ergänzt ein vergangenes um „(überfällig)“. Was Karten zeigen, wählen Sie unter **Sichtbare Attribute** in den **Ansichtseinstellungen**.

Das Menü **Aktionen** einer Karte enthält **Aufgaben-URL kopieren**, **Aufgaben-ID kopieren**, **Bearbeiten**, **Verschieben nach** und **Löschen**. Ein Klick auf die Karte selbst öffnet sie zum Bearbeiten.

## Swimlanes nach Zuständigen

Steht **Swimlanes** auf **Zuständig**, bekommt jedes Mitglied mit einer Aufgabe auf dem Board eine eigene Zeile mit Spalten. Aufgaben ohne Zuständige stehen unter **Nicht zugewiesen**. Ziehen Sie eine Karte in die Swimlane eines anderen Mitglieds, um sie abzugeben. Dieses Mitglied ersetzt das Mitglied der Swimlane, aus der die Karte kam, und alle anderen Zuständigen bleiben.

## Das Board für sich einrichten

Klicken Sie auf **Filter**, um das Board einzugrenzen, etwa indem Sie unter **Zuständige** ein Mitglied wählen. **Sortieren** ordnet die Karten in jeder Spalte. Ohne Sortierung behalten die Karten die Reihenfolge, in die Sie sie gezogen haben.

Ziehen Sie einen Spaltenkopf nach links oder rechts, um diesen Status zu verschieben. Sie können die Status auch unter **Sichtbare Spalten** in den **Ansichtseinstellungen** umsortieren. Dort stehen auch **Nach oben** und **Nach unten** zur Verfügung. Schalten Sie dort einen Status aus, um seine Spalte auszublenden, oder schalten Sie **Ohne Status** für Aufgaben ohne Status ein. Die Schaltflächen am Ende der Filterzeile sind **Eingeklappte Spalten**, **Ausgeklappte Spalten**, **Kompakte Karten** und **Volle Karten**.

Dieses Layout, Ihre Filter, Ihre Sortierung und Ihre Swimlanes werden nur für Sie gespeichert. Wählen Sie im Ansichtswechsler **Neue Ansicht erstellen**, um es als Ansicht zu behalten, die nur Sie sehen.

**Gruppiert nach** in den **Ansichtseinstellungen** kann die Spalten stattdessen aus einem anderen Auswahlattribut bilden, etwa **Priorität**. Das Ziehen einer Karte ändert dann dieses Attribut. Der Rest dieser Seite geht davon aus, dass das Board nach **Status** gruppiert ist.

## Die Status ändern

Die Spalten sind die Optionen des Aufgabenattributs **Status**: anfangs Zu erledigen, In Bearbeitung und Erledigt. Klicken Sie am Ende des Boards auf **Status hinzufügen**, um einen anzulegen. Klicken Sie auf den Kopf einer Spalte, um sie umzubenennen, ihre Farbe zu ändern, sie auszublenden oder einzuklappen, oder klicken Sie auf **Status löschen**. **Konfetti** in diesem Menü lässt Konfetti auf dem Bildschirm aller regnen, die eine Karte in diesen Status ziehen, für den ganzen Arbeitsbereich. Sie können auch [die Optionen unter Benutzerdefinierte Attribute bearbeiten](/de/help/custom-attributes/edit-the-options-in-a-select-field).

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Status bearbeiten | {{ fact:roles.can.fields.manage }} Das gilt für Hinzufügen, Umbenennen, Löschen, Farben und **Konfetti** |
| **Erledigt** | Sie können ihn umbenennen. Solange er der einzige Status im Abschnitt **Abgeschlossen** von **Status** ist, hat sein Menü kein **Status löschen**, weil eine Aufgabe einen Status braucht, der sie als abgeschlossen markiert |
| Von Hand umsortieren | Nicht, solange eine Sortierung gesetzt ist. Ziehen innerhalb einer Spalte zeigt „Die Karten sind nach“ und das Feld. Heben Sie die Sortierung zuerst auf |
| Swimlanes | **Keine Swimlanes** oder **Zuständig**. Eine Aufgabe mit zwei Zuständigen steht in beiden Swimlanes |
| Lange Spalten | Karten laden seitenweise. Scrollen Sie in einer Spalte nach unten, um die nächsten zu laden. Mit Swimlanes endet eine Spalte mit weiteren Karten mit einer Schaltfläche, die deren Anzahl nennt, etwa „3 weitere anzeigen“ |
| Ihr Layout | Spaltenreihenfolge, ausgeblendete Spalten, Filter, Sortierung und Swimlanes gelten nur für Sie. Die eigene Reihenfolge des Attributs **Status** ist der Ausgangspunkt für alle Mitglieder |
| Eine Karte löschen | Verschiebt die Aufgabe zu **Gelöschte Einträge**. Siehe [Einen gelöschten Eintrag wiederherstellen](/de/help/records/restore-deleted-records) |
