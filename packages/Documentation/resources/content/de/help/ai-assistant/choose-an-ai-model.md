---
title: KI-Modell auswählen
description: Wählen Sie das Modell hinter dem Assistenten pro Unterhaltung oder lassen Sie Auto für sich entscheiden.
order: 3
updated: "2026-10-02"
related: [help/ai-assistant/ai-credits-and-limits, help/ai-assistant/ask-questions-about-your-data]
source: 653ac75b9318
---

Die Modellauswahl sitzt im Nachrichtenfeld. Ein Klick zeigt, welche KI-Modelle
Ihr Arbeitsbereich nutzen kann. **Auto** ist die Voreinstellung und wählt ein
passendes Modell für Sie aus. Sie brauchen dieses Menü nur, wenn Sie selbst
zwischen Geschwindigkeit und Tiefe abwägen möchten.

![Die geöffnete Modellauswahl über dem Nachrichtenfeld mit Auto, Claude- und GPT-Modellen sowie selbst gehosteten Modellen](/help-assets/ai-assistant/choose-an-ai-model-1.png)

## Was in der Liste steht

Welche Modelle erscheinen, hängt von Ihrem Tarif ab und bei selbst gehosteten
Installationen davon, was der Betreiber eingerichtet hat. In Relaticle Cloud:

| Modell | Verfügbarkeit | Credit-Multiplikator |
|--------|---------------|----------------------|
| Auto | Alle | Hängt vom gewählten Modell ab |
| Claude Sonnet | Alle | 1x |
| Claude Opus | Pro | 3x |
| GPT-5-Modelle | Pro | 1,5x |

Modelle mit einem gelben Abzeichen **Pro** brauchen einen Pro-Arbeitsbereich.
In der Testphase werden sie freigeschaltet, sobald der
Arbeitsbereich einen eigenen Eintrag enthält. Bis dahin bietet die Auswahl
die Modelle, die allen offenstehen. Der Multiplikator skaliert, was eine
Nachricht an Credits kostet. Siehe
[KI-Credits und Ratenlimits](/de/help/ai-assistant/ai-credits-and-limits).

Selbst gehostete Arbeitsbereiche können den Assistenten auch auf eigene
Modelle richten (Ollama oder jeden OpenAI-kompatiblen Endpunkt). Diese
erscheinen nach der Einrichtung in derselben Auswahl.

## Wie sich die Wahl verhält

Ihre Auswahl wird in dem Browser gespeichert, in dem Sie sie getroffen haben,
und gilt für alle Nachrichten, die Sie ab dann senden. Sie gilt pro Person,
andere Mitglieder wählen also selbst. Der Wechsel zurück zu **Auto** ist
jederzeit unbedenklich.
