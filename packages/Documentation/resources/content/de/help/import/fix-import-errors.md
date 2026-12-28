---
title: Importfehler beheben
description: Was jeder abgelehnte Upload und jeder markierte Wert bedeutet, wie Sie ihn unter Prüfen korrigieren oder überspringen und fehlgeschlagene Zeilen laden.
order: 4
updated: "2026-12-27"
related: [help/import/prepare-your-csv, help/import/what-each-record-type-needs, help/import/update-existing-records]
source: 9ceceecabd5b
---

Korrigieren oder überspringen Sie jeden Wert, den der Import unter **Prüfen** markiert, bevor Sie auf **Import starten** klicken, denn ein noch markierter Wert wird nicht importiert. Zeilen, die beim Import fehlschlagen, erhalten Sie als CSV unter **Fehlgeschlagene Zeilen herunterladen** zurück, damit Sie sie korrigieren und nur diese Zeilen importieren.

:::who
{{ fact:roles.can.data.import }}
:::

## Der Upload wird abgelehnt

Die Meldung erscheint unter der Upload-Fläche.

| Meldung | Lösung |
|---|---|
| Maximal {{ fact:import.max_rows }} Zeilen sind erlaubt. | Teilen Sie die Datei in Teile mit bis zu {{ fact:import.max_rows }} Zeilen und importieren Sie jeden |
| Zeile 2 ist kein UTF-8-Text. Wählen Sie in Excel Datei > Speichern unter > CSV UTF-8 und laden Sie die Datei erneut hoch. | Speichern Sie die Datei wie beschrieben als CSV UTF-8 und laden Sie sie erneut hoch |
| Die erste Zeile wird als Spaltennamen gelesen, und diese Datei hat darunter keine Zeilen. Fügen Sie einen Eintrag pro Zeile hinzu und laden Sie die Datei erneut hoch. | Schreiben Sie die Spaltennamen in die erste Zeile und darunter einen Eintrag pro Zeile |
| CSV file is empty | Die Datei hat keine Spaltennamen. Exportieren Sie sie erneut aus ihrer Quelle. Diese Meldung erscheint auf Englisch |
| Doppelte Spaltennamen gefunden. | Benennen Sie eine der Spalten mit gleichem Namen um |

Eine Datei über {{ fact:import.max_file_size }} wird beim Hochladen abgelehnt. Teilen Sie sie genauso.

## Zuordnen geht nicht weiter

| Was Sie sehen | Lösung |
|---|---|
| **Erforderlich: Name** (oder **Titel**) und ein deaktiviertes **Weiter** | Ordnen Sie eine Spalte Name zu, oder Titel bei Aufgaben und Notizen |
| **Doppelte Einträge vermeiden** | Klicken Sie auf **Zurück** und ordnen Sie eine Abgleichspalte zu, oder auf **Ohne Zuordnung fortfahren**, um jede Zeile neu anzulegen. Siehe [Bestehende Einträge per Import aktualisieren](/de/help/import/update-existing-records) |
| Eine Spalte wurde nicht zugeordnet | Öffnen Sie ihre Liste **Zuordnen zu** und wählen Sie das Attribut |

## Unter Prüfen markierte Werte

Ein markierter Wert trägt ein Warnzeichen, und seine Spalte hat in der Liste links einen Punkt. Öffnen Sie die Spalte und ihren Reiter **Prüfung erforderlich** und zeigen Sie auf das Warnzeichen, um die Meldung zu lesen.

::::steps
1. Überschreiben Sie den Wert oder wählen Sie bei einem Auswahlattribut eine Option. Die Korrektur gilt für jede Zeile mit diesem Wert und verschiebt ihn nach **Geändert**.
2. Oder klicken Sie auf **Diesen Wert überspringen**, um diese Zeilen ohne ihn zu importieren. Er wandert nach **Übersprungen**.
3. Klicken Sie auf **Weiter**, wenn **Prüfung erforderlich** in jeder Spalte 0 zeigt.
::::

| Meldung | Lösung |
|---|---|
| Eine E-Mail-Adresse wird als ungültig gemeldet | Korrigieren Sie die Adresse oder überspringen Sie sie |
| Ungültiges Zahlenformat. Erwartet: Punkt | Entfernen Sie Buchstaben und Währungszeichen. Schreibt die Datei `24,50`, stellen Sie **Dezimaltrennzeichen** auf **Komma** |
| Ungültige Auswahl. Erlaubt sind: ... | Wählen Sie eine der genannten Optionen, oder legen Sie die Option zuerst im Attribut an und laden Sie erneut hoch |
| Ungültiges Datumsformat. Erwartet: ISO-Standard | Stellen Sie **Datumsformat** auf **Europäisch** (Tag zuerst) oder **Amerikanisch** (Monat zuerst). Korrigieren Sie dann jedes Datum, das noch markiert ist |
| Dieses Attribut nimmt höchstens 5 Werte auf. | Die Zelle hat mehr Werte als **Maximale Anzahl an Werten** des Attributs. Überspringen Sie sie, entfernen Sie die überzähligen Werte in der Datei oder erhöhen Sie das Maximum unter **Benutzerdefinierte Attribute**, und laden Sie erneut hoch |
| Kein Treffer für Unternehmen mit 'ramp.com' im Feld Eintrags-ID | Die Spalte enthält Domains, keine IDs. Gehen Sie mit **Zurück** zu **Zuordnen** und wählen Sie unter **Abgleichen nach** die **Domain** |
| Der Wert muss true oder false sein (zulässig: true, false, 1, 0, yes, no). | Schreiben Sie `true`, `false`, `yes`, `no`, `1` oder `0` |

Ein Datum wie `03/04/2027` steht unter **Europäisch** für den 3. April und unter **Amerikanisch** für den 4. März. Stellen Sie also das Format ein, bevor Sie etwas korrigieren. Daten im Format `JJJJ-MM-TT` lassen sich nur auf eine Weise lesen.

## Zeilen, die beim Import fehlschlagen

**Import abgeschlossen** zählt die fehlgeschlagenen Zeilen, und **Fehlgeschlagene Zeilen herunterladen** gibt sie als CSV mit Ihren Spalten und einer Spalte **Importfehler** zurück. Dieselbe Datei bleibt unter **Einstellungen des Arbeitsbereichs**, **Importverlauf**, **Fehlgeschlagene Zeilen** abrufbar. Korrigieren Sie diese Zeilen und importieren Sie nur sie. Die erfolgreichen Zeilen sind schon gespeichert.

| Importfehler | Lösung |
|---|---|
| Name is required and was empty. | Tragen Sie den Namen ein. Eine leere Pflichtzelle wird unter **Prüfen** nicht markiert |
| Ein Datum, das für das gewählte Format ungültig ist | Schreiben Sie das Datum als `JJJJ-MM-TT`, stellen Sie **Datumsformat** für diese Spalte auf **ISO-Standard** und importieren Sie die Zeile erneut |
| Ein Wert, den schon ein anderer Eintrag hat | Jede E-Mail-Adresse und jede Domain gehört zu einem Eintrag. Entfernen Sie den Wert oder gleichen Sie stattdessen mit diesem Eintrag ab |

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Rückgängig machen | Nicht möglich. Importieren Sie zuerst ein paar Zeilen und prüfen Sie sie |
| Markierte Werte, die so bleiben | Werden nicht importiert, und es erscheint keine Fehlermeldung. Ein neuer Eintrag lässt das Attribut leer, eine Aktualisierung behält den gespeicherten Wert, und ein markierter Name oder Titel lässt eine neue Zeile fehlschlagen |
| Korrigierte Datumswerte | Ein unter **Prüfen** korrigiertes Datum wird bei jedem **Datumsformat** importiert |
| Datei | Bis zu {{ fact:import.max_rows }} Zeilen und {{ fact:import.max_file_size }}. Siehe [CSV-Datei vorbereiten](/de/help/import/prepare-your-csv) |
| Verlauf | Der **Importverlauf** listet jeden Lauf mit Gesamtzahl, erstellten, aktualisierten, übersprungenen und fehlgeschlagenen Zeilen |
