---
title: Bestehende Daten importieren
description: Importieren Sie Unternehmen, Personen, Verkaufschancen, Aufgaben oder Notizen per CSV. Ordnen Sie Spalten zu und prüfen Sie jeden Wert vor dem Anlegen.
order: 4
updated: "2026-12-04"
related: [help/import/prepare-your-csv, help/import/update-existing-records, help/import/fix-import-errors]
source: 70e4dbe6b619
---

Ein Import legt Einträge aus einer CSV-Datei an: {{ fact:import.record_types }}, bis zu {{ fact:import.max_rows }} Zeilen und {{ fact:import.max_file_size }} pro Datei. Öffnen Sie die Liste, klicken Sie auf **Import / Export** und den Import für diese Liste, ordnen Sie dann die Spalten zu und prüfen Sie jeden Wert, bevor ein Eintrag gespeichert wird.

:::who
{{ fact:roles.can.data.import }}
:::

::::steps
1. Öffnen Sie die Liste, in die Sie importieren: **Unternehmen**, **Personen**, **Verkaufschancen**, **Aufgaben** oder **Notizen**.
2. Klicken Sie auf **Import / Export**, dann auf **Unternehmen importieren**. Die Beschriftung nennt die Liste, in der Sie sind.
3. Legen Sie Ihre Datei auf der Upload-Fläche ab oder klicken Sie auf **CSV-Datei auswählen**, dann auf **Weiter**.
4. Prüfen Sie unter **Zuordnen** das Feld **Zuordnen zu** neben jeder Spalte. Spalten mit passenden Namen ordnen sich selbst zu. Wählen Sie ein anderes Attribut, um eine Zuordnung zu ändern, oder klicken Sie auf ihr **×**, um die Spalte auszulassen. Klicken Sie auf **Weiter**.
5. Öffnen Sie unter **Prüfen** jede Spalte. Ihre Werte stehen unter **Alle**, **Prüfung erforderlich**, **Geändert** und **Übersprungen**. Korrigieren Sie einen Wert direkt oder überspringen Sie ihn, dann klicken Sie auf **Weiter**.
6. Prüfen Sie, wie viele Einträge angelegt und aktualisiert werden, klicken Sie auf **Import starten** und bestätigen Sie mit **Import starten**.
::::

![Der Schritt Map mit den Spalten Name, Domain und LinkedIn der Datei, zugeordnet zu den Attributen Name, Domains und LinkedIn, und einer Vorschau der Werte Ramp und Retool](/help-assets/getting-started/import-your-existing-data-1.png)

Nach dem Abschluss zeigt **Import abgeschlossen**, wie viele Einträge angelegt, aktualisiert und fehlgeschlagen sind.

![Import Complete mit 2 angelegten, 0 aktualisierten und 0 fehlgeschlagenen Einträgen, daneben die Schaltfläche Continue with Rela](/help-assets/getting-started/import-your-existing-data-2.png)

Jeder Import bleibt in den **Einstellungen des Arbeitsbereichs** unter **Importverlauf** mit seinen Zahlen aufgelistet.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Datei | Eine CSV-Datei, bis zu {{ fact:import.max_rows }} Zeilen und {{ fact:import.max_file_size }} |
| Eintragstypen | {{ fact:import.record_types }}, ein Eintragstyp pro Datei |
| Vorhandene Einträge | Ein Import kann Einträge aktualisieren, die Sie schon haben, statt Kopien anzulegen. Siehe [Bestehende Einträge per Import aktualisieren](/de/help/import/update-existing-records) |
| Werte, die der Assistent markiert | [Importfehler beheben](/de/help/import/fix-import-errors) nennt jeden und seine Lösung |
| Spaltenformat | [CSV-Datei vorbereiten](/de/help/import/prepare-your-csv) erklärt Kopfzeilen, Datumswerte und Listen |
