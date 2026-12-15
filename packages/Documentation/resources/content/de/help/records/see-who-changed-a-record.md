---
title: Sehen, wer einen Eintrag geändert hat
description: Der Tab Aktivität zeigt, wer einen Eintrag wann geändert hat. Inhaber und Administratoren sehen alle unter Einstellungen des Arbeitsbereichs, Aktivität.
order: 6
updated: "2026-12-04"
related: [help/records/company-records, help/records/restore-deleted-records, help/records/export-your-data]
source: 54d3cccee705
---

Öffnen Sie das Unternehmen, die Person oder die Verkaufschance und klicken Sie auf den Tab **Aktivität**, der für die letzten {{ fact:activity.retention_days }} Tage zeigt, wer den Eintrag wann angelegt und geändert hat, mit altem und neuem Wert jedes Attributs. Inhaber und Administratoren durchsuchen alle Einträge auf einmal, auch Aufgaben und Notizen, unter **Einstellungen des Arbeitsbereichs**, **Aktivität**.

::::steps
1. Öffnen Sie den Eintrag über **Unternehmen**, **Personen** oder **Verkaufschancen**.
2. Klicken Sie auf den Tab **Aktivität** oder in der **Übersicht** auf **Alle anzeigen** neben **Aktivität**.
3. Suchen Sie den Eintrag im Verlauf, etwa „Pedro Pro hat 2 Attribute geändert“, und klicken Sie darauf, um den alten und neuen Wert jedes Attributs zu sehen.
::::

Der Tab zeigt auch die Notizen und Aufgaben, die dem Eintrag hinzugefügt wurden. Die Änderungen jedes Mitglieds erscheinen, ob in der App, per Import, über die API, über den MCP-Server oder durch Rela, den integrierten KI-Assistenten.

## Der ganze Arbeitsbereich auf einmal

:::who
{{ fact:roles.can.activity.view }}
:::

Klicken Sie oben in der Seitenleiste auf den Namen Ihres Arbeitsbereichs, dann auf **Einstellungen des Arbeitsbereichs** und **Aktivität**. Jede Zeile zeigt **Wann**, **Wer**, **Quelle**, **Aktion**, **Typ**, **Eintrag** und **Änderungen**. **Alle Änderungen ansehen** öffnet alle Änderungen eines Speichervorgangs.

- **Nach Eintragsname suchen** findet die Zeilen eines Eintrags über seinen Namen.
- **Filter** grenzt das Protokoll ein nach **Aktion** (Erstellt, Aktualisiert, Gelöscht, Wiederhergestellt, Importiert, Import fehlgeschlagen), **Typ**, **Wer**, **Quelle** und einem Zeitraum mit **Von** und **Bis**.

Nach dem endgültigen Löschen ist die Seite des Eintrags weg, aber seine Zeilen bleiben hier unter dem Namen, den er hatte. So sehen Sie weiterhin, wer ihn gelöscht hat. Importe erscheinen als je eine Zeile, mit der Zahl der Einträge, die sie angelegt oder aktualisiert haben oder bei denen sie fehlschlugen.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Wie lange der Verlauf bleibt | {{ fact:activity.retention_days }} Tage. Ältere Einträge werden täglich entfernt |
| Aufgaben und Notizen | Kein eigener Tab **Aktivität**. Ihre Änderungen erscheinen unter **Einstellungen des Arbeitsbereichs**, **Aktivität** |
| Mitglieder und Betrachter | Sehen den Tab **Aktivität** eines Eintrags, aber nicht das Protokoll des Arbeitsbereichs |
| Rückgängig machen | Das Protokoll zeigt eine Änderung, kann sie aber nicht umkehren. Ändern Sie den Eintrag zurück, oder [stellen Sie ihn wieder her](/de/help/records/restore-deleted-records), wenn er gelöscht wurde |
| Export | Der Verlauf ist nicht Teil eines [Exports](/de/help/records/export-your-data) |
