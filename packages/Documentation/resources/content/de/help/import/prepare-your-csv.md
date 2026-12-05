---
title: CSV-Datei vorbereiten
description: Speichern Sie eine UTF-8-CSV mit Spaltennamen in der ersten Zeile und einem Eintrag pro Zeile, und benennen Sie jede Spalte nach ihrem Attribut.
order: 1
updated: "2026-12-04"
related: [help/import/what-each-record-type-needs, help/import/fix-import-errors, help/getting-started/import-your-existing-data]
source: 17842c21dd90
---

Speichern Sie die Datei als CSV UTF-8, mit den Spaltennamen in der ersten Zeile und einem Eintrag pro Zeile, bis zu {{ fact:import.max_rows }} Zeilen und {{ fact:import.max_file_size }}. Benennen Sie jede Spalte nach dem Attribut, das sie füllt, damit der Import sie selbst zuordnet.

::::steps
1. Nehmen Sie nur einen Eintragstyp in die Datei: {{ fact:import.record_types }}. Jede Liste hat ihren eigenen Import.
2. Schreiben Sie die Spaltennamen in die erste Zeile. Eine Spalte mit dem Namen eines Attributs, etwa `Name`, `Domains` oder `Position`, wird diesem Attribut automatisch zugeordnet. [Spalten, die jeder Eintragstyp importiert](/de/help/import/what-each-record-type-needs) listet sie auf.
3. Schreiben Sie jeden Wert im Format seines Attributs, nach der Tabelle unten.
4. Speichern Sie als CSV UTF-8. Wählen Sie in Excel **Datei**, **Speichern unter** und dann **CSV UTF-8**.
::::

## Wertformate

| Attributtyp | Schreiben Sie | Beispiel |
|---|---|---|
| Text, Link | Den Wert so, wie er lauten soll | `Head of Product` |
| Zahl, Währung | Ziffern ohne Währungszeichen und ohne Trennzeichen für Tausender | `24000.50` |
| Datum | `JJJJ-MM-TT`. Daten mit Tag oder Monat zuerst gehen auch, wenn Sie unter **Prüfen** **Europäisch** oder **Amerikanisch** wählen | `2027-02-15` |
| Datum und Uhrzeit | `JJJJ-MM-TT HH:MM:SS`, gelesen in Ihrer eigenen Zeitzone | `2027-01-10 09:00:00` |
| E-Mail, Domains | Ein oder mehrere Werte, durch Kommas getrennt | `karim@ramp.com, k@ramp.com` |
| Telefonnummer | Die Nummer so, wie sie lauten soll | `+1 212 555 0101` |
| Auswahl, Optionsfeld, Umschaltflächen | Der Name einer Option, Groß- und Kleinschreibung egal | `Qualification` |
| Mehrfachauswahl, Checkbox-Liste | Namen von Optionen, durch Kommas getrennt | `Referral, Event` |
| Tag-Eingabe | Tags, durch Kommas getrennt. Ein neues Tag kommt in die Liste | `enterprise, renewal` |
| Checkbox, Schalter | `true`, `false`, `yes`, `no`, `1` oder `0` | `yes` |

Setzen Sie einen Wert mit Komma in Anführungszeichen: `"Acme, Inc."`. Eine leere Zelle lässt das Attribut bei einem neuen Eintrag leer.

## Mit einem Export beginnen

Ein Export derselben Liste ist eine gute Vorlage. Klicken Sie auf **Import / Export** und dann auf den Export dieser Liste. Seine Spalte `ID` wird **Eintrags-ID** zugeordnet, womit der Import [diese Einträge aktualisiert](/de/help/import/update-existing-records), statt Kopien anzulegen, und jedes benutzerdefinierte Attribut hat eine eigene Spalte. Verknüpfungsspalten wie **Verantwortlicher** enthalten Namen statt IDs oder E-Mail-Adressen, also entfernen Sie unter **Zuordnen** ihre Zuordnung mit dem **×**. Löschen Sie die Zeilen, die Sie nicht ändern, bearbeiten Sie den Rest und importieren Sie die Datei.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Datei | Eine CSV-Datei, bis zu {{ fact:import.max_rows }} Zeilen und {{ fact:import.max_file_size }}. Teilen Sie eine größere Datei und importieren Sie jeden Teil |
| Kodierung | Nur UTF-8. Eine andere Kodierung wird beim Upload abgelehnt, mit der ersten Zeile, die nicht lesbar ist |
| Spaltennamen | Nur die Buchstaben a bis z, Ziffern, Leerzeichen, `-` und `_` bleiben erhalten. `Größe` kommt also als `Gre` an und muss von Hand zugeordnet werden. Zwei Spalten mit gleichem Namen werden abgelehnt, und eine Spalte ohne Namen wird zu `Column_1`, `Column_2` und so weiter |
| Leere Zeilen | Werden übersprungen, egal wo sie in der Datei stehen |
| Eintragstypen | Einer pro Datei |
| Datumswerte | Ein Format pro Spalte: ISO, Europäisch oder Amerikanisch |
| Zahlen | Ein Dezimaltrennzeichen pro Spalte. Mit **Punkt** wird `1.500` als 1,5 gelesen, wählen Sie also **Komma** für eine Datei, die `1.500,00` schreibt |
