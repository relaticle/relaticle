---
title: KI-Credits und Limits prüfen
description: Jede Nachricht an Rela kostet in Relaticle Cloud mindestens 1 Credit aus dem Monatskontingent. Was jeder Tarif enthält und wie Sie nachkaufen.
order: 4
updated: "2026-12-04"
feature: Billing
related: [help/ai-assistant/choose-an-ai-model, help/workspace/billing-and-plans]
source: bfb0df27f65c
---

In Relaticle Cloud kostet jede Nachricht an Rela, den integrierten KI-Assistenten, mindestens 1 Credit aus dem Monatskontingent Ihres Arbeitsbereichs, und mehr bei einem teureren Modell oder wenn Rela für die Antwort Tools nutzt. Ihr Guthaben steht in den Einstellungen des Arbeitsbereichs unter **Abrechnung**, **KI-Credits**, und das Kontingent erneuert sich jeden Monat an dem Tag, an dem Ihr Abonnement begann.

:::who
Jedes Mitglied sieht das Guthaben. Nur der Inhaber des Arbeitsbereichs kann Credits kaufen.
:::

::::steps
1. Klicken Sie in der Seitenleiste auf den Namen Ihres Arbeitsbereichs, um seine Einstellungen zu öffnen, und öffnen Sie dann **Abrechnung**.
2. Lesen Sie **KI-Credits**: die verfügbaren Credits, wie viel vom Monatskontingent verbraucht ist, und das Datum der Erneuerung.
3. Um nachzukaufen, klicken Sie auf **Weitere Credits kaufen**.
::::

## Was jeder Tarif enthält

{{ fact:credits.table }}

Credits gehören dem ganzen Arbeitsbereich, nicht jeder Person einzeln. Bezahlte Arbeitsbereiche können Credit-Pakete kaufen. Gekaufte Credits werden erst nach dem Monatskontingent verbraucht und verfallen nie. Was jeder Tarif kostet, steht in [Abrechnung und Tarife](/de/help/workspace/billing-and-plans).

## Was eine Nachricht kostet

Eine Antwort kostet den Credit-Multiplikator des Modells plus einen halben Credit für jedes Tool, das Rela nutzt, etwa die Suche nach Einträgen oder einen Vorschlag, aufgerundet. Die Multiplikatoren stehen in [Das KI-Modell für Rela auswählen](/de/help/ai-assistant/choose-an-ai-model). Jede Websuche kostet zusätzlich {{ fact:chat.web_search_credits }} Credits, wie [Mit Rela ein Unternehmen recherchieren](/de/help/ai-assistant/research-a-company-with-rela) erklärt. Die endgültigen Kosten stehen fest, wenn die Antwort fertig ist.

## Wenn die Credits aufgebraucht sind

Der Chat zeigt **Sie haben alle Ihre KI-Credits verbraucht** mit dem Datum der Erneuerung, und neue Nachrichten warten bis dahin. Bezahlte Arbeitsbereiche sehen im selben Hinweis die Schaltfläche **Credits hinzufügen**. Nur Nachrichten an Rela verbrauchen Credits: Der Rest des CRM funktioniert weiter.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Günstigste Antwort | 1 Credit |
| Erneuerung | Monatlich an dem Tag, an dem Ihr Abonnement begann, auch bei Jahrestarifen. Das Kontingent einer Testphase gilt für die ganze Testphase |
| Nachrichten pro Minute | Vom Arbeitsbereich geteilt, je nach Tarif, wie die Tabelle oben zeigt. Darüber zeigt der Chat **Zu schnelles Senden** und sendet Ihre Nachricht dann selbst |
| Verbundene Assistenten | Claude, ChatGPT und andere Clients des MCP-Servers verbrauchen nie Credits |
| Selbst gehostete Installationen | Kein Credit-Limit. Rela läuft mit Ihrem eigenen Anbieterschlüssel oder einem lokalen Modell, und es gilt nur ein Limit pro Minute, das wie im [Self-Hosting-Leitfaden](/de/developers/self-hosting) beschrieben festgelegt wird |
