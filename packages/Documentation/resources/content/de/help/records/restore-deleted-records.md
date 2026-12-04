---
title: Einen gelöschten Eintrag wiederherstellen
description: Gelöschte Einträge bleiben bis zum endgültigen Löschen erhalten. Filtern Sie nach ihnen, haken Sie den Eintrag an und wählen Sie Ausgewählte wiederherstellen.
order: 4
updated: "2026-12-04"
related: [help/records/company-records, help/records/export-your-data, help/records/see-who-changed-a-record]
source: cc0eb4acff9b
---

Gelöschte Unternehmen, Personen, Verkaufschancen, Aufgaben und Notizen behalten ihre Werte und Verknüpfungen unter **Gelöschte Einträge**, bis jemand sie endgültig löscht. Öffnen Sie ihre Liste, fügen Sie den Filter **Gelöschte Einträge** mit **nur** hinzu, haken Sie den Eintrag an und klicken Sie auf **Ausgewählte wiederherstellen**.

:::who
{{ fact:roles.can.records.delete }}
:::

::::steps
1. Öffnen Sie die Liste des Eintragstyps in der Seitenleiste, etwa **Unternehmen**. Unter **Verkaufschancen** wählen Sie **Alle Verkaufschancen** im Ansichtswechsler, unter **Notizen** **Alle Notizen**, denn Board und Karten haben keine Auswahlkästchen.
2. Klicken Sie auf **Filter** und wählen Sie **Gelöschte Einträge**, das letzte Feld der Liste. Wählen Sie dann **nur**. Die Liste zeigt jetzt nur gelöschte Einträge.
3. Haken Sie den Eintrag an, oder mehrere.
4. Klicken Sie in der Leiste unten in der Liste auf **Ausgewählte wiederherstellen**, dann auf **Wiederherstellen**.
::::

Der Eintrag kehrt mit seinen Werten und Verknüpfungen in seine Liste zurück: die Personen und Verkaufschancen eines Unternehmens und die Aufgaben und Notizen daran. Sein Tab **Aktivität** behält den Verlauf der letzten {{ fact:activity.retention_days }} Tage. Um zur normalen Liste zurückzukehren, klicken Sie am Filter-Chip auf **Gelöschte Einträge entfernen**.

## Einen Eintrag löschen

Klicken Sie auf der Seite eines Eintrags auf die Schaltfläche **Aktionen** (drei Punkte), dann auf **Eintrag löschen** und **Löschen**. In einer Liste haken Sie die Zeilen an und wählen **Mehr**, **Ausgewählte löschen**. In beiden Fällen verschwindet der Eintrag aus Listen, Suche und Board und wandert zu **Gelöschte Einträge**.

## Einen Eintrag endgültig löschen

Haken Sie bei gesetztem **nur** den Eintrag an und wählen Sie dann **Mehr**, **Ausgewählte endgültig löschen** und **Löschen**. Das entfernt den Eintrag dauerhaft, und in Relaticle lässt er sich nicht wiederherstellen. {{ fact:roles.can.records.force_delete }} Im Zweifel [exportieren Sie die Einträge](/de/help/records/export-your-data) vorher.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Wie lange gelöschte Einträge bleiben | Bis jemand sie endgültig löscht. Sie laufen nicht von selbst ab |
| Den ganzen Arbeitsbereich löschen | Entfernt jeden Eintrag, gelöscht oder nicht, {{ fact:deletion.grace_days }} Tage nachdem der Inhaber den Arbeitsbereich gelöscht hat |
| Domains und E-Mail-Adressen, die inzwischen vergeben sind | Die Domains eines gelöschten Unternehmens und die E-Mail-Adressen einer gelöschten Person sind für andere Einträge frei. Hat ein anderer Eintrag eine davon übernommen, bricht die Wiederherstellung mit „1 Eintrag wurde nicht wiederhergestellt“ ab und nennt den Wert und wer ihn hat. Ändern Sie zuerst diesen Eintrag |
| Verknüpfte Einträge | Ein gelöschtes Unternehmen lässt seine Personen, Verkaufschancen, Aufgaben und Notizen bestehen. Die Wiederherstellung verknüpft sie wieder |
| Endgültig löschen | Dauerhaft. Keine Liste, kein Filter und keine Wiederherstellung holt den Eintrag zurück |
| Verlauf | Das Protokoll **Aktivität** des Arbeitsbereichs behält {{ fact:activity.retention_days }} Tage lang, wer einen Eintrag gelöscht und wiederhergestellt hat, auch nach dem endgültigen Löschen. Siehe [Sehen, wer einen Eintrag geändert hat](/de/help/records/see-who-changed-a-record) |
