---
title: Ergebnisse einer Sequenz ansehen
description: Lesen Sie Antwortrate und Kontaktrate, vergleichen Sie Schritte und Teammitglieder, wählen Sie einen Zeitraum und exportieren Sie die Personen dahinter.
order: 6
updated: "2026-12-25"
related: [help/sequences/work-through-the-steps, help/sequences/share-a-sequence, help/records/export-your-data]
source: ba0f8b96d1e5
---

Öffnen Sie die Sequenz, klicken Sie auf **Empfänger**, dann auf **Auswertung**. Sie sehen, wie viele Personen geantwortet haben, wie viele Personen jeden Schritt erreicht haben und warum Läufe endeten.

:::who
{{ fact:roles.can.records.view }}
:::

![Die Auswertung einer Sequenz mit Antwortrate, Kontaktrate, den Personen bei jedem Schritt und einem Diagramm der Personen, die in jeder Woche gestartet sind](/help-assets/sequences/see-the-results-of-a-sequence-1.png)

## Die zwei Raten lesen

| Rate | Was sie zählt |
|---|---|
| **Antwortrate** | Die Personen, die geantwortet haben, von denen, die eine E-Mail bekommen haben |
| **Kontaktrate** | Die Personen, die Sie erreicht haben, von denen, die gestartet sind. Eine Antwort, ein gebuchtes Meeting und **Kontakt hergestellt** zählen alle |

Ein Beispiel: 40 Personen starten, und 30 davon haben bisher eine E-Mail bekommen. 6 antworten, und 4 andere erreichen Sie am Telefon. Die Antwortrate ist 20 %, also 6 von 30. Die Kontaktrate ist 25 %, also 10 von 40.

Jede Person zählt in einer Rate einmal, auch wenn sie die Sequenz zweimal durchlaufen hat.

## Schritte und Teammitglieder vergleichen

Die Tabelle der Schritte zeigt, wie viele Personen jeden Schritt erreicht haben und wie viele derer, die seine E-Mail bekamen, darauf geantwortet haben.

Ist mehr als ein Mitglied für Personen in der Sequenz zuständig, zeigt eine zweite Tabelle die Raten jeder zuständigen Person.

**Erfasst** zählt, was passiert ist, zum Beispiel gesendete E-Mails, Antworten und Abmeldungen. **Beendet, weil** zeigt, warum Läufe endeten. Klicken Sie auf eine Zahl, um die Personen dahinter aufzulisten. Das Diagramm zeigt die Personen nach der Woche, in der sie gestartet sind.

## Einen Zeitraum wählen

Klicken Sie auf **Start jederzeit** und wählen Sie die letzten 30, 90 oder 365 Tage, oder geben Sie **Von** und **Bis** ein. Es zählt der Tag, an dem eine Person aufgenommen wurde, nicht der Tag ihrer Antwort.

## Die Liste exportieren

Klicken Sie auf **Exportieren**, um die Personen in der Liste als Datei zu bekommen. Die Filter und die Suche gelten dabei. Jede Zeile enthält den Eintrag, die Person, die E-Mail-Adresse, die zuständige Person, den Status, den Grund für das Ende, die Zahl der gesendeten E-Mails und die Datumsangaben.

Die Datei kommt in Ihrem **Posteingang** an, wie jeder andere [Export](/de/help/records/export-your-data). {{ fact:roles.can.data.export }}

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Kein verbundenes Postfach | Relaticle kann keine Antworten finden, daher gibt es keine Antwortrate |
| Späte Antworten | Zählen bis zu {{ fact:sequences.listen_days }} Tage nach dem letzten Schritt. Ein Meeting nach dem Ende zählt nicht |
| Öffnungen und Klicks | Werden nicht erfasst |
| Gelöschte Einträge | Fehlen in jeder Zahl. Eine Zeile unter den Tabellen nennt, wie viele es sind |
