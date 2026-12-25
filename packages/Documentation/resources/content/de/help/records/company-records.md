---
title: Mit Unternehmenseinträgen arbeiten
description: Ein Unternehmenseintrag enthält Unternehmen, Verantwortlichen und Domains. Seine Seite bündelt verknüpfte Personen, Aufgaben, Notizen und Änderungen.
order: 1
updated: "2026-12-25"
related: [help/records/people-records, help/getting-started/create-your-first-company, help/records/see-who-changed-a-record]
source: a29e58a4a631
---

Ein Unternehmenseintrag erfasst ein Unternehmen, an das Sie verkaufen oder mit dem Sie arbeiten: seinen Verantwortlichen, standardmäßig bis zu {{ fact:records.max_domains }} Domains, sein LinkedIn sowie jede verknüpfte Person, Aufgabe und Notiz. Um seine Details zu ändern, öffnen Sie es über **Unternehmen** in der Seitenleiste und klicken Sie auf **Bearbeiten**.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Klicken Sie in der Seitenleiste auf **Unternehmen**. **Alle Unternehmen** listet jedes Unternehmen auf, das neueste zuerst.
2. Klicken Sie auf den Namen eines Unternehmens, um seine Seite zu öffnen, oder auf **Vorschau öffnen** neben dem Namen, um es in einem Seitenbereich zu lesen, ohne die Liste zu verlassen.
3. Um es zu ändern, klicken Sie auf **Bearbeiten**, ändern Sie **Name**, **Verantwortlicher**, **ICP**, **Domains**, **LinkedIn** oder Ihre eigenen Attribute und klicken Sie auf **Speichern**.
4. Um eine Person hinzuzufügen, die dort arbeitet, öffnen Sie den Tab **Personen** und klicken Sie auf **Erstellen**. Die Person wird mit diesem Unternehmen verknüpft.
::::

![Eine Unternehmensseite mit Details links und den Tabs Overview, Activity, People, Tasks, Notes, Emails und Meetings rechts](/help-assets/records/company-records-1.png)

## Die Felder

| Feld | Was es enthält |
|---|---|
| **Name** | Der Name des Unternehmens. Das einzige Pflichtfeld |
| **Verantwortlicher** | Das Mitglied, das für das Unternehmen zuständig ist. **Erstellen** setzt Sie selbst ein |
| **ICP** | Ein Schalter für „passt zu unserem idealen Kundenprofil“, praktisch als Listenfilter |
| **Domains** | Die Web-Domains des Unternehmens. Der Import erkennt bestehende Unternehmen daran |
| **LinkedIn** | Die LinkedIn-Seite des Unternehmens |

Jedes benutzerdefinierte Attribut, das Ihr Arbeitsbereich für Unternehmen anlegt, erscheint hier ebenfalls.

## Die Eintragsseite

Links stehen **Details**, **Eintragsinfo** (wer das Unternehmen wann angelegt hat) und bei aktiver E-Mail- und Kalendersynchronisierung **Kommunikationsanalyse**. Darüber liegen **Bearbeiten** und die Schaltfläche **Aktionen** (drei Punkte) mit **Seiten-URL kopieren**, **Eintrags-ID kopieren** und **Eintrag löschen**. Unter dem Namen fügen zwei Symbolschaltflächen eine verknüpfte Notiz oder Aufgabe hinzu. Bei aktiver E-Mail steht **E-Mail verfassen** daneben. Enthält Ihr Tarif [Sequenzen](/de/help/sequences/enroll-people-in-a-sequence), finden Sie dort auch **In Sequenz aufnehmen**.

| Tab | Was er zeigt |
|---|---|
| **Übersicht** | Hier öffnet sich die Seite: Highlights, die nächste fällige Aufgabe und die neuesten Aktivitäten, Notizen, Aufgaben und E-Mails, jeweils mit **Alle anzeigen** |
| **Aktivität** | Änderungen am Unternehmen, die neuesten zuerst, für die letzten {{ fact:activity.retention_days }} Tage. Siehe [Sehen, wer einen Eintrag geändert hat](/de/help/records/see-who-changed-a-record) |
| **Personen** | Die Personen bei diesem Unternehmen, mit **Erstellen** und **Suche** |
| **Aufgaben**, **Notizen** | Hier verknüpfte Aufgaben und Notizen, mit **Erstellen**, **Verknüpfen** für eine bestehende und **Suche** |
| **E-Mails**, **Meetings** | Mit dem Unternehmen verknüpfte E-Mails und Meetings, bei aktiver E-Mail- und Kalendersynchronisierung |

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Name | Pflichtfeld |
| Domains | Bis zu {{ fact:records.max_domains }} pro Unternehmen, außer **Maximale Anzahl an Werten** am Attribut wird geändert. Jede Domain gehört zu einem Unternehmen. Eine Domain, die schon ein anderes Unternehmen hat, wird mit „ist bereits einem anderen Eintrag zugewiesen“ abgelehnt |
| **Domains** löschen | **Domains** ist ein Attribut mit der Markierung **System**. Sie können es unter **Benutzerdefinierte Attribute** bearbeiten, aber nicht löschen. **ICP** und **LinkedIn** lassen sich deaktivieren |
| Verantwortlicher | Ein Mitglied pro Unternehmen |
| Verkaufschancen | Die Unternehmensseite hat keinen Tab für Verkaufschancen. Filtern Sie **Verkaufschancen** nach **Unternehmen**, um sie aufzulisten |
| Logo | Wird von der Domain des Unternehmens geladen, wenn die Installation eine Logoquelle eingerichtet hat. Ein Hochladen gibt es nicht |
| Ein Unternehmen löschen | Seine Personen, Verkaufschancen, Aufgaben und Notizen bleiben bestehen. Siehe [Einen gelöschten Eintrag wiederherstellen](/de/help/records/restore-deleted-records) |
