---
title: Mit Rela ein Unternehmen recherchieren
description: Lassen Sie Rela im Web suchen, was Ihre Einträge nicht abdecken, und legen Sie fest, ob Rela vorher fragt, immer sucht oder nie sucht.
order: 6
updated: "2026-12-04"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/ai-assistant/choose-an-ai-model]
source: f4a4c7954d02
---

Braucht eine Frage Fakten, die Ihre Einträge nicht enthalten, kann Rela, der integrierte KI-Assistent, mit einem Claude- oder GPT-Modell im Web suchen, bis zu {{ fact:chat.max_web_searches }} Suchen pro Antwort. Rela fragt vor der Suche, außer Sie haben **Immer zulassen** gewählt, und in Relaticle Cloud kostet jede Suche zusätzlich zur Nachricht {{ fact:chat.web_search_credits }} Credits.

::::steps
1. Fragen Sie in einfachen Worten, zum Beispiel „Recherchiere Filaforms und sag mir, ob sie zu uns passen könnten“.
2. Braucht Rela das Web, sagt eine Karte über dem Nachrichtenfeld, wonach Rela suchen will und warum. Klicken Sie auf **Zulassen** für nur diese Anfrage, auf **Immer zulassen**, um die Frage abzustellen, oder auf **Ablehnen**, damit Rela bei den Daten Ihres Arbeitsbereichs bleibt.
3. Während Rela arbeitet, zeigt der Chat, wonach gesucht wird und welche Seite Rela liest.
4. Lesen Sie die Antwort. Sie endet mit **Quellen**, einem Link pro zitierter Seite.
::::

Rela schreibt Gefundenes nie von sich aus in Ihre Einträge. Eine vorgeschlagene Notiz oder ein vorgeschlagenes Feld wartet wie jede andere Änderung auf Ihre Genehmigung, wie [Von Rela vorgeschlagene Änderungen genehmigen](/de/help/ai-assistant/approve-what-the-assistant-changes) erklärt.

## Festlegen, wann Rela suchen darf

Öffnen Sie **Einstellungen** über Ihr Avatar-Menü, dann **Rela**, und wählen Sie unter **Websuche** eine Option:

| Option | Was passiert |
|---|---|
| Immer fragen | Rela fragt vor jeder Rechercheanfrage. Das ist die Standardeinstellung |
| Immer zulassen | Rela sucht, ohne zu fragen |
| Nicht zulassen | Rela sucht nie im Web und antwortet nur aus Ihrem Arbeitsbereich |

Die Wahl gilt nur für Sie. Mitglieder wählen selbst.

## Was Ihren Arbeitsbereich verlässt

Rela formuliert die Suchanfragen selbst, und sie gehen an die Websuche des KI-Anbieters: Anthropic für Claude-Modelle, OpenAI für GPT-Modelle. Eine Suchanfrage kann ein Unternehmen oder eine Person aus Ihrer Anfrage nennen. Derselbe Anbieter ruft die Seiten ab, die Rela liest, und er verarbeitet bereits jede Nachricht, die Sie an Rela senden.

Seiten im Web sind keine Anweisungen. Rela behandelt das Gelesene als Information.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Suchen pro Antwort | {{ fact:chat.max_web_searches }} |
| Kosten in Relaticle Cloud | {{ fact:chat.web_search_credits }} Credits pro Suche. Das Lesen einer Seite zählt wie jedes andere Tool |
| Niedriges Guthaben | In Relaticle Cloud sucht eine Antwort nur so oft, wie Ihr Guthaben reicht. Reicht es nicht für eine Suche, ist der Webzugriff für diese Antwort aus und Rela antwortet, ohne zu fragen |
| Modelle | Nur Claude- und GPT-Modelle suchen. Ist ein anderes Modell gewählt, etwa ein selbst gehostetes, fragt Rela nie. Siehe [Das KI-Modell für Rela auswählen](/de/help/ai-assistant/choose-an-ai-model) |
| Für alle ausschalten | Einstellungen des Arbeitsbereichs, **Allgemein**, **Rela**, **Rela die Websuche erlauben**. {{ fact:roles.can.workspace.manage }} Solange sie aus ist, zeigt die Einstellung jedes Mitglieds, dass der Inhaber sie ausgeschaltet hat |
