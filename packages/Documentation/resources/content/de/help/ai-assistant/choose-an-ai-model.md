---
title: Das KI-Modell für Rela auswählen
description: Wählen Sie das Modell hinter Rela im Nachrichtenfeld oder lassen Sie Auto stehen. In Relaticle Cloud skaliert der Credit-Multiplikator die Kosten.
order: 3
updated: "2026-12-04"
related: [help/ai-assistant/ai-credits-and-limits, help/ai-assistant/ask-questions-about-your-data, help/ai-assistant/research-a-company-with-rela]
source: 7fb0e51856a0
---

Klicken Sie im Nachrichtenfeld auf **KI-Modell auswählen** und wählen Sie ein Modell, oder lassen Sie **Auto** stehen: Auto nutzt das erste Modell, das Ihr Arbeitsbereich nutzen darf, und wechselt zum nächsten, wenn ein Anbieter ausfällt. In Relaticle Cloud skaliert der Credit-Multiplikator jedes Modells, was eine Nachricht kostet, und mit **Pro** markierte Modelle brauchen den Pro-Tarif oder höher.

::::steps
1. Öffnen Sie den Chat mit Rela, dem integrierten KI-Assistenten, unter **Start** oder mit **Rela fragen**.
2. Klicken Sie neben der Senden-Schaltfläche auf **KI-Modell auswählen**. Dort steht die aktuelle Wahl, standardmäßig **Auto**.
3. Wählen Sie ein Modell aus der Liste. Ein Häkchen markiert das verwendete.
::::

![Die geöffnete Modellauswahl über dem Nachrichtenfeld mit Auto, Sonnet 5.5, Sonnet 5, GPT 5.5 und Opus 5.5, danach drei selbst gehostete Modelle](/help-assets/ai-assistant/choose-an-ai-model-1.png)

## Modelle und ihre Kosten

{{ fact:chat.models }}

Der Multiplikator skaliert, was eine Nachricht in Credits kostet, wie [KI-Credits und Limits prüfen](/de/help/ai-assistant/ai-credits-and-limits) erklärt. Auto kostet so viel wie das Modell, das es gewählt hat.

Ein Modell, das Ihr Tarif nicht enthält, trägt ein **Pro**-Abzeichen, und ein Klick darauf zeigt **Im Pro-Tarif verfügbar.** mit einem Link **Upgrade**. In der Testphase und bei einem Tarif, der noch nicht belastet wurde, heißt das Abzeichen **Gesperrt**. Ein Klick darauf zeigt **Nach Ihrer ersten Abozahlung stehen Ihnen Premium-Modelle zur Verfügung.** mit einem Link **Abrechnung ansehen**.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Für wen die Wahl gilt | Nur für Sie. Mitglieder wählen selbst, und der volle Chat merkt sich Ihre Wahl in dem Browser, in dem Sie sie getroffen haben |
| Selbst gehostete Modelle | Eine Installation kann Ollama oder einen OpenAI-kompatiblen Endpunkt hinzufügen. Diese Modelle stehen am Ende derselben Liste |
| Websuche | Nur Claude- und GPT-Modelle können im Web suchen. Siehe [Mit Rela ein Unternehmen recherchieren](/de/help/ai-assistant/research-a-company-with-rela) |
| Ein ausgefallener Anbieter | Auto wechselt zum nächsten Modell. Ein selbst gewähltes Modell zeigt stattdessen den Fehler |
