---
title: Bestehende Einträge per Import aktualisieren
description: Ein Import aktualisiert einen Eintrag statt eine Kopie anzulegen, wenn eine Zeile über Eintrags-ID, E-Mail, Telefon oder Domain passt. Notizen kommen immer neu.
order: 3
updated: "2026-12-04"
related: [help/import/what-each-record-type-needs, help/import/fix-import-errors, help/records/export-your-data]
source: 2135a40ac59f
---

Ein Import aktualisiert einen Eintrag, statt eine Kopie anzulegen, wenn eine Zeile zu ihm passt: Personen über Eintrags-ID, E-Mail oder Telefon, Unternehmen über Eintrags-ID oder Domain, Verkaufschancen und Aufgaben über die Eintrags-ID. Vor **Import starten** zeigt die Zusammenfassung, wie viele Einträge erstellt und wie viele aktualisiert werden.

:::who
{{ fact:roles.can.data.import }}
:::

::::steps
1. Nehmen Sie eine Abgleichspalte in die Datei: eine Spalte `ID` aus einem Export oder die E-Mail-Adressen der Personen oder die Domains der Unternehmen.
2. Laden Sie die Datei hoch. Prüfen Sie unter **Zuordnen**, dass die Spalte **Eintrags-ID**, **E-Mail-Adressen**, **Telefonnummer** oder **Domains** zugeordnet ist.
3. Korrigieren oder überspringen Sie unter **Prüfen** die markierten Werte und klicken Sie auf **Weiter**.
4. Lesen Sie die Zusammenfassung. Steht bei den Aktualisierungen eine 1, hat eine Zeile ihren Eintrag gefunden. Klicken Sie auf **Import starten** und bestätigen Sie mit **Import starten**.
::::

Sind mehrere Abgleichspalten zugeordnet, nutzt der Import für jede Zeile nur die erste aus Eintrags-ID, E-Mail, Domain und Telefon. Eine Datei ohne Abgleichspalte für ihren Eintragstyp öffnet **Doppelte Einträge vermeiden**, wenn Sie unter **Zuordnen** auf **Weiter** klicken. Klicken Sie auf **Zurück**, um eine zuzuordnen, oder auf **Ohne Zuordnung fortfahren**, um jede Zeile neu anzulegen.

## Was eine Aktualisierung ändert

| In der Datei | Was mit dem Eintrag geschieht |
|---|---|
| Ein Wert in einer zugeordneten Spalte | Ersetzt den gespeicherten Wert |
| Eine leere Zelle in einer zugeordneten Spalte | Leert das Attribut. Name, Titel und Verknüpfungen behalten ihren Wert |
| Eine nicht zugeordnete Spalte oder ein unter **Prüfen** übersprungener Wert | Lässt den gespeicherten Wert, wie er ist |
| Neue E-Mail-Adressen, Domains oder Optionen einer Mehrfachauswahl | Kommen zu den vorhandenen hinzu |
| Einträge in einer Spalte, die mehrere verknüpft | Kommen zu den schon verknüpften hinzu. Eine Spalte, die einen Eintrag verknüpft, ersetzt ihn |
| Zwei Zeilen, die zum selben Eintrag passen | Die spätere Zeile aktualisiert, was die frühere geschrieben hat |
| Eine Eintrags-ID, zu der es keinen Eintrag gibt | Die Zeile wird übersprungen. Der **Importverlauf** zählt sie unter **Übersprungen** |

## Über einen Export aktualisieren

Der Abgleich über die Eintrags-ID ist am zuverlässigsten, weil keine zwei Einträge dieselbe haben.

1. Exportieren Sie die Liste wie unter [Einträge als CSV oder Excel exportieren](/de/help/records/export-your-data). Die Datei hat eine Spalte `ID`.
2. Ändern Sie die Werte, löschen Sie die Zeilen, die Sie nicht ändern, und lassen Sie `ID` unverändert.
3. Importieren Sie die Datei. `ID` wird **Eintrags-ID** von selbst zugeordnet.

```
ID,Name,Email,Job Title
01m912vg8j39v9w3t9sx8ff1t3,Karim Atiyeh,karim.atiyeh@ramp.com,
```

Diese Zeile hat `karim.atiyeh@ramp.com` neben Karims erste E-Mail-Adresse gesetzt und seine Position geleert. Hat eine Zeile der Datei eine `ID`, wird eine Zeile mit leerer `ID` übersprungen. Importieren Sie neue Einträge in einer eigenen Datei.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Verkaufschancen und Aufgaben | Abgleich nur über die Eintrags-ID |
| Notizen | Werden nie aktualisiert. Jede Zeile legt eine Notiz an, auch mit einer Spalte `ID` |
| Gelöschte Einträge | Werden nicht gefunden. Eine Zeile, deren Eintrags-ID zu einem gelöschten Eintrag gehört, wird übersprungen. Eine Zeile, deren E-Mail, Telefon oder Domain zu einem gehört, legt einen neuen Eintrag an |
| Rückgängig machen | Nicht möglich. Importieren Sie zuerst ein paar Zeilen und prüfen Sie sie |
| E-Mail-Adressen und Domains anderer Einträge | Jede E-Mail-Adresse und jede Domain gehört zu einem Eintrag. Eine Zeile, die über die ID zu einem Eintrag passt, aber eine E-Mail-Adresse oder Domain eines anderen Eintrags trägt, schlägt fehl und steht unter **Fehlgeschlagene Zeilen herunterladen** |
