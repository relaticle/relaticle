---
title: Einträge als CSV oder Excel exportieren
description: Exportieren Sie Unternehmen, Personen, Verkaufschancen, Aufgaben oder Notizen aus der Liste. CSV und Excel folgen Ihren Filtern und kommen in Ihren Posteingang.
order: 5
updated: "2026-12-04"
related: [help/import/update-existing-records, help/import/prepare-your-csv, help/records/restore-deleted-records]
source: 6588d3f94d66
---

Ein Export lädt die Einträge einer Liste als CSV-Datei und als Excel-Datei herunter, mit den Spalten, die Sie wählen, und nur den Einträgen, die Ihre Filter zeigen. Öffnen Sie die Liste, klicken Sie auf **Import / Export** und den Export dieser Liste, etwa **Unternehmen exportieren**, dann auf **Export**, und laden Sie die Datei aus Ihrem Posteingang, sobald sie fertig ist.

:::who
{{ fact:roles.can.data.export }}
:::

::::steps
1. Öffnen Sie die Liste in der Seitenleiste: **Unternehmen**, **Personen**, **Verkaufschancen**, **Aufgaben** oder **Notizen**. Fügen Sie zuerst einen **Filter** hinzu, wenn Sie nur einige Einträge wollen.
2. Klicken Sie auf **Import / Export**, dann auf **Unternehmen exportieren** (oder **Personen exportieren**, **Verkaufschancen exportieren**, **Aufgaben exportieren**, **Notizen exportieren**).
3. Schalten Sie unter **Spalten** jede Spalte aus, die Sie nicht wollen, oder benennen Sie ihre Überschrift um. **Alle abwählen** schaltet alle Spalten aus.
4. Klicken Sie auf **Export**. Ein Hinweis nennt, wie viele Zeilen der Export enthalten wird.
5. Ist er fertig, enthält die Posteingang-Schaltfläche neben dem Suchfeld **Export abgeschlossen** mit zwei Links. Klicken Sie auf **Lade .csv herunter** oder **Lade .xlsx herunter**.
::::

Um nur einige Einträge zu exportieren, haken Sie ihre Zeilen in der Liste an (unter **Verkaufschancen** wählen Sie zuerst **Alle Verkaufschancen** im Ansichtswechsler, unter **Notizen** **Alle Notizen**) und klicken Sie in der Leiste, die unten erscheint, auf **Unternehmen exportieren** (oder den Export dieser Liste).

## Was die Datei enthält

Ein Export beginnt mit der **ID** jedes Eintrags, sofern Sie diese Spalte nicht ausschalten. Behalten Sie sie, wenn die Datei der Ausgangspunkt für das [Aktualisieren von Einträgen per Import](/de/help/import/update-existing-records) ist. Danach folgen die integrierten Felder, wer den Eintrag wie angelegt hat (**Erstellungsquelle**), wann er angelegt und zuletzt geändert wurde, und eine Spalte für jedes benutzerdefinierte Attribut. Datum und Uhrzeit stehen in Ihrer eigenen Zeitzone, die die Überschrift nennt, etwa „Erstellt am (Europe/Berlin)“.

| Eintragstyp | Enthält außerdem |
|---|---|
| Unternehmen | Verantwortlicher, Anzahl der Personen, Anzahl der Verkaufschancen |
| Personen | Unternehmen, Löschdatum |
| Verkaufschancen | Unternehmen, **Ansprechpartner**, Anzahl der Notizen und Aufgaben |
| Aufgaben | Titel |
| Notizen | Titel, Löschdatum |

Im Board **Pipeline** und im Aufgaben-Board enthält der Export jeden Eintrag, auf den die Filter passen, auch die in ausgeblendeten Spalten und die ohne Phase oder Status.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Wer herunterladen kann | Nur die Person, die den Export gestartet hat, solange sie Mitglied seines Arbeitsbereichs ist |
| Eine Liste pro Export | Jeder Export enthält einen Eintragstyp. Exportieren Sie jede Liste, um alle zu erhalten |
| Gelöschte Einträge | Nur enthalten, wenn der Filter **Gelöschte Einträge** der Liste sie einschließt |
| Aktivität | Der Änderungsverlauf ist in keinem Export enthalten |
| Zurück nach Relaticle | Ein Export ist keine Sicherung, die sich selbst wiederherstellt. Holen Sie Einträge mit einem [Import](/de/help/import/update-existing-records) zurück |
