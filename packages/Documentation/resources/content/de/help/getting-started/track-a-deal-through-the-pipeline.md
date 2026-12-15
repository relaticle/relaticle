---
title: Eine Verkaufschance durch die Pipeline führen
description: Eine Verkaufschance ist ein laufender Verkauf. Legen Sie sie über Erstellen an und ziehen Sie ihre Karte über das Pipeline-Board, wenn der Verkauf vorankommt.
order: 3
updated: "2026-12-04"
related: [help/getting-started/add-your-first-person, help/records/opportunity-records, help/custom-attributes/edit-the-options-in-a-select-field]
source: e61d1c2c04d8
---

Eine Verkaufschance ist ein laufender Verkauf und erscheint als Karte in der Spalte ihrer Phase auf dem Board **Pipeline** unter **Verkaufschancen**. Kommt der Verkauf voran, ziehen Sie die Karte in die nächste Spalte, und die neue Phase wird beim Ablegen gespeichert.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Klicken Sie in der Seitenleiste auf **Verkaufschancen**. Die Seite öffnet mit **Pipeline**, dem Board.
2. Klicken Sie auf **Erstellen**.
3. Geben Sie einen Namen in **Name** ein. Wählen Sie ein **Unternehmen** und einen **Ansprechpartner**, und füllen Sie **Betrag** und **Abschlussdatum** aus, wenn Sie sie kennen. **Phase** beginnt mit der ersten Phase.
4. Klicken Sie auf **Erstellen**. Die Karte erscheint in der Spalte ihrer Phase.
5. Wenn der Verkauf vorankommt, ziehen Sie die Karte in die nächste Spalte. Jede Spalte zeigt, wie viele Karten sie enthält.
::::

![Das Board Pipeline mit Verkaufschancen für Airbnb, Stripe, Notion, Linear, Apple und Vercel in den Spalten Prospecting, Qualification und Needs Analysis](/help-assets/getting-started/track-a-deal-through-the-pipeline-1.png)

## Die Phase im Eintrag ändern

Öffnen Sie die Verkaufschance, klicken Sie auf **Bearbeiten**, wählen Sie eine neue **Phase** und klicken Sie auf **Speichern**. Die **Aktivität** des Eintrags zeigt, wer die Phase wann geändert hat, egal wo die Änderung stattfand.

## Das Board anordnen

Klicken Sie oben auf dem Board auf **Ansichtseinstellungen**. Schalten Sie unter **Sichtbare Spalten** eine Phase aus, um ihre Spalte auszublenden, oder schalten Sie **Ohne Phase anzeigen** ein, um eine Spalte für Verkaufschancen ohne Phase hinzuzufügen. **Gruppiert nach** bildet die Spalten statt aus **Phase** aus einem anderen Einfachauswahl-Attribut.

## Phasen umbenennen oder hinzufügen

**Phase** ist ein Auswahl-Attribut, seine Optionen sind also die Phasen. Klicken Sie oben in der Seitenleiste auf den Namen Ihres Arbeitsbereichs, dann auf **Einstellungen des Arbeitsbereichs**, **Benutzerdefinierte Attribute** und **Verkaufschancen**, und wählen Sie im Menü der Zeile **Phase** den Eintrag **Bearbeiten**. Dort können Sie die Phasen umbenennen, umfärben, neu ordnen oder ergänzen, wie [Optionen eines Auswahl-Attributs bearbeiten](/de/help/custom-attributes/edit-the-options-in-a-select-field) erklärt.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Pflichtfeld | Nur **Name** |
| Anfangsphasen | Akquise, Qualifizierung, Bedarfsanalyse, Nutzenversprechen, Entscheider identifizieren, Wahrnehmungsanalyse, Angebot/Preisangebot, Verhandlung/Prüfung, Gewonnen und Verloren. Ein Arbeitsbereich, der für Kundenbetreuung, Recruiting, Fundraising oder Investitionen eingerichtet wurde, beginnt stattdessen mit Phasen für diese Arbeit |
| Phase | Eine Phase pro Verkaufschance |
| **Phase** löschen | **Phase** ist ein **System**-Attribut. Sie können es bearbeiten, aber nicht löschen |
