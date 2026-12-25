---
title: Mit Verkaufschancen arbeiten
description: Eine Verkaufschance erfasst einen laufenden Verkauf mit Betrag, Abschlussdatum und Phase, verknüpft mit Unternehmen und Person, im Board oder als Liste.
order: 3
updated: "2026-12-25"
related: [help/getting-started/track-a-deal-through-the-pipeline, help/custom-attributes/edit-the-options-in-a-select-field, help/records/company-records]
source: 578d6aaad4b7
---

Eine Verkaufschance erfasst einen laufenden Verkauf: seinen Betrag, sein Abschlussdatum, seine Phase, das Unternehmen, mit dem er läuft, und Ihren Ansprechpartner dort. **Verkaufschancen** in der Seitenleiste öffnet das Board **Pipeline**, auf dem jede Verkaufschance eine Karte in der Spalte ihrer Phase ist, und **Vorschau öffnen** auf der Karte zeigt den ganzen Eintrag.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Klicken Sie in der Seitenleiste auf **Verkaufschancen**. Die Seite öffnet sich auf **Pipeline**, dem Board.
2. Fahren Sie mit der Maus über eine Karte und klicken Sie auf **Vorschau öffnen**, um die Verkaufschance in einem Seitenbereich zu lesen. **Eintrag öffnen** dort öffnet ihre ganze Seite.
3. Um sie zu ändern, klicken Sie auf die Karte, ändern Sie **Name**, **Unternehmen**, **Ansprechpartner** oder ein anderes Feld und klicken Sie auf **Absenden**. Auf der Seite der Verkaufschance öffnet **Bearbeiten** dieselben Felder mit **Speichern**.
4. Um sie im Board in eine andere Phase zu verschieben, ziehen Sie die Karte in diese Spalte, oder klicken Sie auf die Schaltfläche **Aktionen** der Karte und wählen Sie **Verschieben nach**.
5. Wählen Sie nach **Verschieben nach** die neue Phase. Die Karte wechselt in diese Spalte.
::::

## Die Felder

| Feld | Was es enthält |
|---|---|
| **Name** | Worum es beim Verkauf geht. Das einzige Pflichtfeld |
| **Unternehmen** | Das Unternehmen, mit dem der Verkauf läuft |
| **Ansprechpartner** | Die Person, mit der Sie beim Unternehmen arbeiten |
| **Betrag** | Was der Verkauf wert ist. Karten zeigen ihn standardmäßig |
| **Abschlussdatum** | Wann er abgeschlossen sein soll. Karten zeigen „Schließt heute“, „Schließt morgen“ oder das Datum mit „(überfällig)“ |
| **Phase** | Wo er in Ihrer Pipeline steht. Seine Optionen sind Ihre Phasen |

Jedes benutzerdefinierte Attribut, das Ihr Arbeitsbereich für Verkaufschancen anlegt, erscheint hier ebenfalls.

## Board und Liste

Öffnen Sie den Ansichtswechsler (**Pipeline**) und wählen Sie **Alle Verkaufschancen**, um stattdessen eine sortierbare Tabelle zu erhalten. Im Board grenzt **Filter** jede Spalte ein, und **Sortieren** ordnet die Karten innerhalb jeder Spalte. Ohne Sortierung behalten die Karten die Reihenfolge, in die Sie sie gezogen haben.

Mit **Ansichtseinstellungen** gestalten Sie das Board. **Gruppiert nach** baut die Spalten aus einem anderen Einfachauswahl-Attribut. **Sichtbare Spalten** blendet eine Spalte aus, und **Ohne Phase anzeigen** fügt eine Spalte für Verkaufschancen ohne Phase hinzu. **Swimlanes** teilt das Board in eine Bahn pro Unternehmen. **Sichtbare Attribute** legt fest, was jede Karte zeigt, und **Attribut zur Ansicht hinzufügen** ergänzt weitere. **Attributbezeichnungen anzeigen** und **Leere Attribute ausblenden** ändern, wie sich eine Karte liest.

Die Schaltflächen am Ende der Filterzeile wechseln zwischen **Eingeklappte Spalten** und **Ausgeklappte Spalten** sowie zwischen **Kompakte Karten** und **Volle Karten**. Jede Spalte hat **Verkaufschance hinzufügen**, das eine Verkaufschance in dieser Phase anlegt. Das Board speichert Ihre Einstellungen, Filter und Sortierung nur für Sie. Wählen Sie **Neue Ansicht erstellen** im Ansichtswechsler, um das Board als Ansicht zu speichern.

Das Kopfmenü einer Phase kann die Phase umbenennen, umfärben, ausblenden, einklappen oder löschen und **Konfetti** für Karten einschalten, die in sie gezogen werden. Phasen zu ändern erfordert das Recht, benutzerdefinierte Attribute zu verwalten. {{ fact:roles.can.fields.manage }}

## Die Eintragsseite

Die Seite öffnet sich auf **Übersicht**. Dort steht die Phase auf einer Leiste mit allen Phasen, dann **Betrag**, **Abschlussdatum**, **Unternehmen**, **Ansprechpartner** und die nächste fällige Aufgabe sowie die neuesten Aktivitäten, Notizen, Aufgaben und E-Mails. Es folgen die Tabs **Aktivität**, **Aufgaben** und **Notizen**, dazu **E-Mails** und **Meetings** bei aktiver E-Mail- und Kalendersynchronisierung. Der Kopf hat **Bearbeiten** und die Schaltfläche **Aktionen** (drei Punkte) mit **Seiten-URL kopieren**, **Eintrags-ID kopieren** und **Eintrag löschen**.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Name | Pflichtfeld |
| Phase | Eine Phase pro Verkaufschance |
| Unternehmen und Ansprechpartner | Je eines |
| Integrierte Attribute löschen | **Betrag**, **Abschlussdatum** und **Phase** sind Attribute mit der Markierung **System**. Sie können sie unter **Benutzerdefinierte Attribute** bearbeiten, aber nicht löschen |
| Betrag | Eine gemeinsame Währung für alle Verkaufschancen, eingestellt am Attribut **Betrag** |
