---
title: Einträge als CSV oder Excel exportieren
description: Exportieren Sie Unternehmen, Personen, Verkaufschancen, Aufgaben oder Notizen aus der Liste. CSV und Excel folgen Ihren Filtern und kommen in Ihren Posteingang.
order: 5
updated: "2026-12-25"
related: [help/import/update-existing-records, help/import/prepare-your-csv, help/records/restore-deleted-records]
source: 7a297c25e3b4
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

Die Personen in einer Sequenz zum Nachfassen haben ihren eigenen Export. Siehe [Ergebnisse einer Sequenz ansehen](/de/help/sequences/see-the-results-of-a-sequence#die-liste-exportieren).

## Was die Datei enthält

Ein Export enthält die Spalten unten in dieser Reihenfolge, danach eine Spalte für jedes benutzerdefinierte Attribut. Behalten Sie **ID**, wenn die Datei der Ausgangspunkt für das [Aktualisieren von Einträgen per Import](/de/help/import/update-existing-records) ist. Datum und Uhrzeit stehen in Ihrer eigenen Zeitzone, die die Überschrift nennt, etwa „Erstellt am (Europe/Berlin)“.

| Eintragstyp | Spalten |
|---|---|
| Unternehmen | ID, Unternehmensname, Arbeitsbereich, Verantwortlicher, Erstellt von, Anzahl der Personen, Anzahl der Verkaufschancen, Erstellt am, Aktualisiert am, Erstellungsquelle |
| Personen | ID, Workspace, Creator, Erstellungsquelle, Company, Name, Erstellt am, Aktualisiert am, Gelöscht am |
| Verkaufschancen | ID, Name der Verkaufschance, Unternehmen, Ansprechpartner, Arbeitsbereich, Erstellt von, Anzahl der Notizen, Anzahl der Aufgaben, Erstellt am, Aktualisiert am, Erstellungsquelle |
| Aufgaben | ID, Workspace, Creator, Creation source, Title, Erstellt am, Aktualisiert am |
| Notizen | ID, Workspace, Creator, Creation source, Title, Erstellt am, Aktualisiert am, Gelöscht am |

Einige Überschriften in den Exporten von Personen, Aufgaben und Notizen stehen auf Englisch, so wie die Datei sie schreibt.

Im Board **Pipeline** und im Aufgaben-Board enthält der Export jeden Eintrag, auf den die Filter passen, auch die in ausgeblendeten Spalten und die ohne Phase oder Status.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Wer herunterladen kann | Nur die Person, die den Export gestartet hat, solange sie Mitglied seines Arbeitsbereichs ist |
| Eine Liste pro Export | Jeder Export enthält einen Eintragstyp. Exportieren Sie jede Liste, um alle zu erhalten |
| Gelöschte Einträge | Nur enthalten, wenn der Filter **Gelöschte Einträge** der Liste sie einschließt |
| Aktivität | Der Änderungsverlauf ist in keinem Export enthalten |
| Zurück nach Relaticle | Ein Export ist keine Sicherung, die sich selbst wiederherstellt. Holen Sie Einträge mit einem [Import](/de/help/import/update-existing-records) zurück |
