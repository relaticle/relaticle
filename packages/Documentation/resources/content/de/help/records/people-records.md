---
title: Mit Personeneinträgen arbeiten
description: Ein Personeneintrag hält E-Mail-Adressen, Telefon, Position und Unternehmen einer Person fest. Seine Seite bündelt ihre Aufgaben, Notizen und Änderungen.
order: 2
updated: "2026-12-25"
related: [help/records/company-records, help/getting-started/add-your-first-person]
source: 07f33d56abb1
---

Ein Personeneintrag erfasst jemanden, mit dem Sie arbeiten: standardmäßig bis zu {{ fact:records.max_emails }} E-Mail-Adressen, eine Telefonnummer, Position, LinkedIn und das Unternehmen der Person. Klicken Sie in der Seitenleiste auf **Personen** und dann auf einen Namen, um ihre Seite zu öffnen, wo **Bearbeiten** ihre Details ändert und die Tabs ihre Aufgaben, Notizen und ihren Verlauf zeigen.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Klicken Sie in der Seitenleiste auf **Personen**. Die Liste zeigt Unternehmen, E-Mail-Adressen und Position jeder Person.
2. Klicken Sie auf einen Namen, um die Seite der Person zu öffnen, oder auf **Vorschau öffnen** daneben, um sie in einem Seitenbereich zu lesen.
3. Um sie zu ändern, klicken Sie auf **Bearbeiten**, ändern Sie **Name**, **Unternehmen**, **E-Mail-Adressen**, **Telefonnummer**, **Position**, **LinkedIn** oder Ihre eigenen Attribute und klicken Sie auf **Speichern**.
4. Ist das Unternehmen der Person noch nicht in Relaticle, klicken Sie neben **Unternehmen** auf **Unternehmen erstellen**, geben Sie die Unternehmensdaten ein und speichern Sie sie. Es ist dann in **Unternehmen** ausgewählt und kann mit der Person gespeichert werden.
::::

Sie können eine Person auch im Tab **Personen** eines Unternehmens hinzufügen, was sie mit diesem Unternehmen verknüpft, oder viele auf einmal [per Import](/de/help/import/what-each-record-type-needs).

## Die Felder

| Feld | Was es enthält |
|---|---|
| **Name** | Der Name der Person. Das einzige Pflichtfeld |
| **Unternehmen** | Das eine Unternehmen, zu dem sie gehört. Es verlinkt auf die Seite des Unternehmens |
| **E-Mail-Adressen** | Ihre E-Mail-Adressen. Der Import erkennt bestehende Personen daran |
| **Telefonnummer** | Eine Nummer, mit Länderauswahl |
| **Position** | Ihre Rolle |
| **LinkedIn** | Ihr LinkedIn-Profil |

Jedes benutzerdefinierte Attribut, das Ihr Arbeitsbereich für Personen anlegt, erscheint hier ebenfalls.

## Die Eintragsseite

Die Seite hat denselben Kopf wie ein Unternehmen: **Bearbeiten**, die Schaltfläche **Aktionen** (drei Punkte) mit **Seiten-URL kopieren**, **Eintrags-ID kopieren** und **Eintrag löschen** sowie Symbolschaltflächen, die eine verknüpfte Notiz oder Aufgabe hinzufügen. Enthält Ihr Tarif [Sequenzen](/de/help/sequences/enroll-people-in-a-sequence), finden Sie dort auch **In Sequenz aufnehmen**. Ihre Tabs sind **Übersicht**, **Aktivität**, **Aufgaben** und **Notizen**, dazu **E-Mails** und **Meetings** bei aktiver E-Mail- und Kalendersynchronisierung. Eine Person hat keinen Tab **Personen**. Öffnen Sie ihr Unternehmen, um Kollegen zu sehen.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Name | Pflichtfeld |
| E-Mail-Adressen | Bis zu {{ fact:records.max_emails }} pro Person, außer **Maximale Anzahl an Werten** am Attribut wird geändert. Jede Adresse gehört zu einer Person. Eine Adresse, die schon eine andere Person hat, wird mit „ist bereits einem anderen Eintrag zugewiesen“ abgelehnt |
| **E-Mail-Adressen** löschen | **E-Mail-Adressen** ist ein Attribut mit der Markierung **System**. Sie können es unter **Benutzerdefinierte Attribute** bearbeiten, aber nicht löschen. **Telefonnummer**, **Position** und **LinkedIn** lassen sich deaktivieren |
| Unternehmen | Ein Unternehmen pro Person |
| Telefonnummer | Eine Nummer pro Person |
