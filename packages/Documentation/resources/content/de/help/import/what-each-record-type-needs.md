---
title: Spalten, die jeder Eintragstyp importiert
description: Jeder Import braucht eine Spalte Name oder Titel. Weitere Spalten füllen Attribute oder verknüpfen Unternehmen, Personen, Verkaufschancen und Mitglieder.
order: 2
updated: "2026-12-04"
related: [help/import/prepare-your-csv, help/import/update-existing-records, help/import/fix-import-errors]
source: 9849003651a1
---

Jeder Import braucht eine zugeordnete Spalte: **Name** für Unternehmen, Personen und Verkaufschancen und **Titel** für Aufgaben und Notizen. Jede weitere zugeordnete Spalte füllt ein Attribut, verknüpft die Zeile über **Abgleichen nach** mit einem anderen Eintrag oder bestimmt als **Eintrags-ID** den Eintrag, der aktualisiert wird.

| Eintragstyp | Pflichtspalte | Aktualisiert einen Eintrag, gefunden über |
|---|---|---|
| Unternehmen | Name | Eintrags-ID, Domain |
| Personen | Name | Eintrags-ID, E-Mail, Telefon |
| Verkaufschancen | Name | Eintrags-ID |
| Aufgaben | Titel | Eintrags-ID |
| Notizen | Titel | Nie: jede Zeile legt eine Notiz an |

## Eine Spalte mit vorhandenen Einträgen verknüpfen

| Eintragstyp | Verknüpfungen, die Sie zuordnen können |
|---|---|
| Unternehmen | **Verantwortlicher** |
| Personen | **Unternehmen** |
| Verkaufschancen | **Unternehmen**, **Ansprechpartner** |
| Aufgaben | **Unternehmen**, **Personen**, **Verkaufschancen**, **Zuständig** |
| Notizen | **Unternehmen**, **Personen**, **Verkaufschancen** |

Ein benutzerdefiniertes Attribut vom Typ Eintrag ist ebenfalls eine Verknüpfung und wird genauso zugeordnet.

Eine Verknüpfungsspalte ordnet sich selbst mit **Eintrags-ID** zu. Das funktioniert nur, wenn die Spalte IDs aus einem Export enthält. Wählen Sie sonst das Feld, das Ihre Datei enthält:

::::steps
1. Öffnen Sie unter **Zuordnen** das Attribut neben der Verknüpfungsspalte, etwa **Unternehmen**.
2. Zeigen Sie in der Liste auf die Verknüpfung, um **Abgleichen nach** zu öffnen.
3. Wählen Sie das Feld, das Ihre Spalte enthält: **Eintrags-ID**, **Domain**, **E-Mail**, **Telefon** oder **Name**.
::::

| Abgleichen nach | Gilt für | Wenn kein Eintrag passt |
|---|---|---|
| **Eintrags-ID** | Jede Verknüpfung | Der Wert wird unter **Prüfen** markiert und nicht verknüpft |
| **Domain** | Unternehmen | Ein Unternehmen mit dieser Domain wird angelegt und verknüpft |
| **E-Mail**, **Telefon** | Personen | Eine Person mit dieser E-Mail-Adresse oder Telefonnummer wird angelegt und verknüpft |
| **E-Mail** | Verantwortlicher, Zuständig | Der Wert wird markiert. Nur Mitglieder des Arbeitsbereichs können verantwortlich oder zuständig sein |
| **Name** | Unternehmen, Personen | Ein neuer Eintrag wird angelegt, auch wenn es einen mit diesem Namen gibt. Zeilen derselben Datei mit diesem Namen werden mit demselben neuen Eintrag verknüpft |

## Beispieldateien

Diese Dateien wurden so importiert, jeweils mit den Verknüpfungen auf **Domain** oder **E-Mail**. Die Spaltennamen stammen aus einem Arbeitsbereich mit englischen Attributnamen.

```
Name,Domain,LinkedIn,Account Owner
Ramp,ramp.com,https://www.linkedin.com/company/ramp,pro@relaticle.test
Loom,loom.com,https://www.linkedin.com/company/loom,pro@relaticle.test
```

```
Name,Email,Phone,Job Title,Company
Karim Atiyeh,karim@ramp.com,+1 212 555 0101,CTO,ramp.com
Joe Thomas,joe@loom.com,+1 415 555 0102,CEO,loom.com
```

```
Name,Company,Point of Contact,Amount,Stage,Close Date
Ramp Expense Sync,ramp.com,karim@ramp.com,24000,Qualification,2027-02-15
```

```
Title,Assignee,Company,Due Date,Priority,Status
Send Ramp the security questionnaire,pro@relaticle.test,ramp.com,2027-01-10 09:00:00,High,To do
```

```
Title,Company,Person
Notes from the Ramp discovery call,ramp.com,karim@ramp.com
```

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Eintragstypen | {{ fact:import.record_types }}, einer pro Datei |
| Verantwortliche und Zuständige | Nur Mitglieder des Arbeitsbereichs, über E-Mail oder Eintrags-ID. Eine Adresse, die zu keinem Mitglied gehört, wird markiert |
| Verknüpfungen zu Verkaufschancen | Aufgaben und Notizen verknüpfen Verkaufschancen nur über die Eintrags-ID |
| Notizen | Werden immer neu angelegt, auch mit einer Spalte `ID` |
| Verknüpfte Einträge, die der Import anlegt | Ein über **Domain** angelegtes Unternehmen oder eine über **E-Mail** oder **Telefon** angelegte Person trägt diesen Wert als Namen und sonst nichts. Importieren Sie Unternehmen und Personen zuerst, um das zu vermeiden |
