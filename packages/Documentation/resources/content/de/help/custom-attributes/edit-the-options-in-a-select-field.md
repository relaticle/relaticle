---
title: Optionen eines Auswahl-Attributs bearbeiten
description: Benennen Sie Optionen einer Auswahl um, ordnen, färben, ergänzen oder entfernen Sie sie, auch Phasen und Aufgabenstatus, in den Einstellungen oder im Board.
order: 4
updated: "2026-12-11"
related: [help/custom-attributes/add-and-manage-fields, help/getting-started/track-a-deal-through-the-pipeline, help/tasks-and-notes/use-the-task-board]
source: 44ff776c2733
---

Wählen Sie **Bearbeiten** im Zeilenmenü des Attributs unter **Einstellungen des Arbeitsbereichs**, **Benutzerdefinierte Attribute**, ändern Sie seine Optionen und klicken Sie auf **Speichern**, dann verwenden Formulare, Filter und Boards die neuen Optionen. Einträge behalten eine umbenannte Option, und eine entfernte Option wird bei den Einträgen gelöscht, die sie hatten.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Klicken Sie oben in der Seitenleiste auf den Namen Ihres Arbeitsbereichs, dann auf **Einstellungen des Arbeitsbereichs** und den Tab **Benutzerdefinierte Attribute**.
2. Wählen Sie den Eintragstyp: **Verkaufschancen** für **Phase**, **Aufgaben** für **Status** und **Priorität**.
3. Wählen Sie **Bearbeiten** im Zeilenmenü des Attributs.
4. Überschreiben Sie den Namen einer Option, um sie umzubenennen, oder klicken Sie auf **Option hinzufügen**, um eine zu ergänzen.
5. Ziehen Sie die Pfeile am Anfang einer Zeile, um neu zu ordnen, oder klicken Sie auf den Papierkorb am Ende, um die Option zu entfernen.
6. Ist **Farboptionen aktivieren** an, wählen Sie die Farbe jeder Option im Feld neben ihrem Namen.
7. Klicken Sie auf **Speichern**.
::::

![Die Optionen von Stage im Formular Edit attribute, jede Phase mit Griff zum Ordnen, Farbfeld, Name und Papierkorb, darunter Add Option](/help-assets/custom-attributes/edit-the-options-in-a-select-field-1.png)

Die Boards bilden ihre Spalten aus den Optionen. Eine Spaltenreihenfolge, die Sie auf einem Board festlegen, und dort ausgeblendete Spalten gelten zusätzlich. Wird Akquise in Neuer Lead umbenannt, heißt die Spalte so, und eine neue Option ergibt eine neue Spalte.

## Abschnitte eines Status-Attributs

**Phase** und der Aufgaben-**Status** sind Status-Attribute. Ihre Optionen stehen in vier Abschnitten: **Nicht begonnen**, **Begonnen**, **Abgeschlossen** und **Abgebrochen**. Der Abschnitt sagt, was eine Option bedeutet, egal wie sie heißt. Eine Aufgabe in **Abgeschlossen** ist erledigt, und eine Verkaufschance in **Abgeschlossen** ist gewonnen.

Klicken Sie unter einem Abschnitt auf **Option hinzufügen**, um dort eine Option anzulegen. Zum Verschieben klicken Sie auf die Pfeile am Ende ihrer Zeile, wählen den **Abschnitt** und klicken auf **Verschieben**. Eine Option, die noch in keinem Abschnitt steht, erscheint unter **Ohne Kategorie**, und ihre Einträge gelten als offen, bis Sie sie verschieben.

## Phasen auf dem Board bearbeiten

Klicken Sie auf dem Verkaufschancen-Board auf den Kopf einer Spalte. Benennen Sie die Phase unter **Name (Phase)** um, wählen Sie eine Farbe oder wählen Sie **Phase löschen**. **Phase hinzufügen** nach der letzten Spalte ergänzt eine. **Phase einklappen** und **Phase ausblenden** ändern nur die Anordnung des Boards und lassen die Optionen unverändert. Das Aufgaben-Board bietet dasselbe mit Status statt Phase.

Vor dem Löschen nennt das Board, wie viele Einträge ihre Phase verlieren, etwa „3 Verkaufschancen haben keinen Wert für Phase.“ Diese Einträge erscheinen in der Spalte **Ohne Phase**, wenn sie in den **Ansichtseinstellungen** aktiviert ist.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Namen der Optionen | Müssen sich innerhalb eines Attributs unterscheiden, ohne Rücksicht auf Groß- und Kleinschreibung |
| Mindestens eine Option | Auswahl, Mehrfachauswahl, Optionsfeld, Umschaltflächen und Checkbox-Liste behalten eine. Das Board lehnt das Löschen der letzten Phase ab, ebenso der letzten noch sichtbaren |
| Abschnitt **Abgeschlossen** | Ein Status-Attribut behält dort mindestens eine Option. Die Einstellungsseite, das Board und Rela, der integrierte KI-Assistent, lehnen es ab, die letzte zu löschen oder hinauszuverschieben. Umbenennen ist erlaubt |
| Optionen pro Attribut | Bis zu {{ fact:attributes.max_options }}, auf der Einstellungsseite, im Board und bei Rela |
| Option in den Einstellungen entfernen | Löscht sie bei jedem Eintrag, der sie hatte, ohne Rückgängig |
| Farben | Nur bei Attributen vom Typ Auswahl, Mehrfachauswahl und Tags mit **Farboptionen aktivieren** |
