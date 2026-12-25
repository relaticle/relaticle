---
title: KI-Credits und Limits prüfen
description: Jede Nachricht an Rela kostet in Relaticle Cloud mindestens 1 Credit aus dem Monatskontingent. Was jeder Tarif enthält und wie Sie nachkaufen.
order: 4
updated: "2026-12-25"
feature: Billing
related: [help/ai-assistant/choose-an-ai-model, help/workspace/billing-and-plans]
source: 6644471c594f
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

## Was ein KI-Text in einer Sequenz kostet

Eine E-Mail in einer Sequenz kann [Texte enthalten, die KI schreibt](/de/help/sequences/create-a-sequence#ki-einen-teil-der-e-mail-schreiben-lassen). Jeder Text verbraucht 1 Credit für jede Person, wenn der Schritt fällig ist. Zum Beispiel verbrauchen 2 Texte in einer E-Mail an 50 Personen 100 Credits. Ein Text, den die KI nicht schreiben konnte, verbraucht keinen.

## Wenn die Credits aufgebraucht sind

Der Chat zeigt **Sie haben alle Ihre KI-Credits verbraucht** mit dem Datum der Erneuerung, und neue Nachrichten warten bis dahin. Bezahlte Arbeitsbereiche sehen im selben Hinweis die Schaltfläche **Credits hinzufügen**. Ein Sequenzschritt mit einem KI-Text wird angehalten, und nichts wird gesendet. Sobald es wieder Credits gibt, klickt die für den Lauf zuständige Person auf **Erneut prüfen**. Der Rest des CRM funktioniert weiter.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Günstigste Antwort | 1 Credit |
| Erneuerung | Monatlich an dem Tag, an dem Ihr Abonnement begann, auch bei Jahrestarifen. Das Kontingent einer Testphase gilt für die ganze Testphase |
| Nachrichten pro Minute | Vom Arbeitsbereich geteilt, je nach Tarif, wie die Tabelle oben zeigt. Darüber zeigt der Chat **Zu schnelles Senden** und sendet Ihre Nachricht dann selbst |
| Verbundene Assistenten | Claude, ChatGPT und andere Clients des MCP-Servers verbrauchen selbst keine Credits. Ein KI-Text in einer Sequenz verbraucht 1 Credit, auch wenn ein Assistent die Person aufgenommen hat |
| Selbst gehostete Installationen | Kein Credit-Limit. Rela läuft mit Ihrem eigenen Anbieterschlüssel oder einem lokalen Modell, und es gilt nur ein Limit pro Minute, das wie im [Self-Hosting-Leitfaden](/de/developers/self-hosting) beschrieben festgelegt wird |
