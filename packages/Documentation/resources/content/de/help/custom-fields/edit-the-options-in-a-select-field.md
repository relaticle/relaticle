---
title: Optionen eines Auswahl-Attributs bearbeiten
description: Benennen Sie Optionen einer Auswahl um, ordnen, färben, ergänzen oder entfernen Sie sie, auch Phasen und Aufgabenstatus, in den Einstellungen oder im Board.
order: 4
updated: "2026-12-05"
related: [help/custom-fields/add-and-manage-fields, help/getting-started/track-a-deal-through-the-pipeline, help/tasks-and-notes/use-the-task-board]
source: e339a53daf88
---

Wählen Sie **Bearbeiten** im Zeilenmenü des Attributs unter **Einstellungen des Arbeitsbereichs**, **Benutzerdefinierte Attribute**, ändern Sie seine Optionen und klicken Sie auf **Absenden**, dann verwenden Formulare, Filter und Boards die neuen Optionen. Einträge behalten eine umbenannte Option, während Einträge mit einer entfernten Option keinen Wert mehr zeigen.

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
7. Klicken Sie auf **Absenden**.
::::

![Die Optionen von Stage im Formular Edit attribute, jede Phase mit Griff zum Ordnen, Farbfeld, Name und Papierkorb, darunter Add Option](/help-assets/custom-fields/edit-the-options-in-a-select-field-1.png)

Die Boards bilden ihre Spalten aus den Optionen. Eine Spaltenreihenfolge, die Sie auf einem Board festlegen, und dort ausgeblendete Spalten gelten zusätzlich. Wird Akquise in Neuer Lead umbenannt, heißt die Spalte so, und eine neue Option ergibt eine neue Spalte.

## Phasen auf dem Board bearbeiten

Klicken Sie auf dem Verkaufschancen-Board auf den Kopf einer Spalte. Benennen Sie die Phase unter **Name (Phase)** um, wählen Sie eine Farbe oder wählen Sie **Phase löschen**. **Phase hinzufügen** nach der letzten Spalte ergänzt eine. **Phase einklappen** und **Phase ausblenden** ändern nur die Anordnung des Boards und lassen die Optionen unverändert. Das Aufgaben-Board bietet dasselbe mit Status statt Phase.

Vor dem Löschen nennt das Board, wie viele Einträge ihre Phase verlieren, etwa „3 Verkaufschancen haben keinen Wert für Phase.“ Diese Einträge erscheinen in der Spalte **Ohne Phase**, wenn sie in den **Ansichtseinstellungen** aktiviert ist.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Namen der Optionen | Müssen sich innerhalb eines Attributs unterscheiden, ohne Rücksicht auf Groß- und Kleinschreibung |
| Mindestens eine Option | Auswahl, Mehrfachauswahl, Optionsfeld, Umschaltflächen und Checkbox-Liste behalten eine. Das Board lehnt das Löschen der letzten Phase ab, ebenso der letzten noch sichtbaren |
| Der Erledigt-Status | Das Board und Rela, der integrierte KI-Assistent, lehnen es ab, den Aufgabenstatus umzubenennen oder zu entfernen, der eine Aufgabe als erledigt markiert. **Bearbeiten** unter **Benutzerdefinierte Attribute** tut das nicht, behalten Sie dort also den Namen Erledigt |
| Optionen pro Attribut | **Neues Attribut erstellen**, das Board und Rela stoppen bei {{ fact:attributes.max_options }}. **Bearbeiten** unter **Benutzerdefinierte Attribute** hat keine Obergrenze |
| Option in den Einstellungen entfernen | Einträge, die sie hatten, zeigen keinen Wert, und ihr Bearbeitungsformular verlangt vor dem Speichern eine andere Option |
| Farben | Nur bei Attributen vom Typ Auswahl und Tag-Eingabe mit **Farboptionen aktivieren** |
