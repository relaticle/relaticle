---
title: Notizen zu Ihren Einträgen anlegen
description: Meeting-Notizen oder Hintergrund als formatierter Text, verknüpft mit Unternehmen, Personen und Verkaufschancen. Anlegen unter Notizen oder im Tab Notizen.
order: 3
updated: "2026-12-26"
related: [help/tasks-and-notes/work-with-tasks, help/records/company-records, help/records/restore-deleted-records]
source: e895c42a7f0b
---

Um eine Notiz zu einem Unternehmen, einer Person oder einer Verkaufschance anzulegen, öffnen Sie den Tab **Notizen** des Eintrags und klicken auf **Erstellen**. Geben Sie einen **Titel** mit bis zu {{ fact:notes.max_title_length }} Zeichen ein, schreiben Sie in **Inhalt** und klicken Sie auf **Erstellen**, um die Notiz an diesem Eintrag zu speichern.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Öffnen Sie die Seite des Eintrags, klicken Sie auf den Tab **Notizen** und dann auf **Erstellen**. Oder klicken Sie in der Seitenleiste auf **Notizen**, dann auf **Erstellen**, und verknüpfen Sie die Einträge unter **Verknüpfungen**.
2. Geben Sie einen **Titel** ein.
3. Schreiben Sie in **Inhalt**. Tippen Sie `/`, um eine Überschrift, eine Liste, eine Tabelle oder ein Bild einzufügen.
4. Klicken Sie auf **Erstellen** oder auf **Erstellen & weiterer Eintrag**, um gleich die nächste anzulegen.
::::

## Eine Notiz an mehreren Einträgen

Eine Notiz kann an mehreren Einträgen zugleich hängen, etwa an einem Unternehmen und den zwei Personen aus dem Meeting. Fügen Sie sie beim Schreiben unter **Verknüpfungen** hinzu, oder klicken Sie später auf **Bearbeiten** und ergänzen Sie weitere.

Im Tab **Notizen** eines Unternehmens oder einer Verkaufschance verknüpft **Verknüpfen** eine bestehende Notiz, und **Trennen** im Menü **Aktionen** einer Zeile entfernt nur die Verknüpfung. Der Tab **Notizen** einer Person hat kein **Verknüpfen** und kein **Trennen**. Ändern Sie dort stattdessen **Verknüpfungen** an der Notiz. **Eintrag löschen** ist etwas anderes: Es entfernt die Notiz von allen Einträgen, an denen sie hängt.

## Eine Notiz wiederfinden

- **Notizen** in der Seitenleiste öffnet die **Karten**, die neuesten zuerst und gruppiert als „Heute erstellt“, „Diese Woche erstellt“ und so weiter. **Suche** findet dort Notiztitel, und **Filter** grenzt die Karten ein.
- Wählen Sie im Ansichtswechsler **Alle Notizen** für eine Tabelle mit **Titel**, **Verknüpfungen**, **Erstellt von** und **Erstellt am**.
- Der Tab **Notizen** jedes Eintrags listet die verknüpften Notizen, mit einer eigenen **Suche**.
- Die **Suche** in der Seitenleiste findet eine Notiz über ihren Titel oder ihren Text.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Titel | Pflichtfeld, bis zu {{ fact:notes.max_title_length }} Zeichen. Ein längerer wird beim Speichern abgelehnt |
| **Inhalt** | Ein Systemattribut: Sie können es nicht löschen und seinen Typ nicht ändern |
| Checklisten | Nur die **Beschreibung** einer Aufgabe hat sie. Nutzen Sie in einer Notiz eine Aufzählung |
| Bilder in **Inhalt** | PNG, JPEG, GIF oder WebP, jeweils bis zu {{ fact:editor.max_image_size }} |
| Wer eine Notiz sieht | Alle im Arbeitsbereich, die Einträge sehen dürfen. Private Notizen gibt es nicht |
| Suche | **Suche** in den **Karten** findet nur Titel. Die **Suche** in der Seitenleiste liest auch den Text in **Inhalt** |
| Tab einer Person | Kein **Verknüpfen** und kein **Trennen**. Bearbeiten Sie stattdessen die **Verknüpfungen** der Notiz |
| Löschen | Entfernt die Notiz von allen Einträgen. Sie wandert zu **Gelöschte Einträge**, siehe [Einen gelöschten Eintrag wiederherstellen](/de/help/records/restore-deleted-records) |
