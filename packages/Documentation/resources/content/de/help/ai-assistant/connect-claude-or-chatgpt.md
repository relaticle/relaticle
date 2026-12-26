---
title: Claude oder ChatGPT mit Relaticle verbinden
description: Fügen Sie Relaticle zu Claude oder ChatGPT hinzu, genehmigen Sie auf dem Zustimmungsbildschirm einen Arbeitsbereich und Ihr Assistent liest und ändert Einträge.
order: 5
updated: "2026-12-25"
related: [docs/mcp/overview, help/ai-assistant/ask-questions-about-your-data, help/ai-assistant/ai-credits-and-limits]
source: '231473800076'
---

Fügen Sie Relaticle in Claude als benutzerdefinierten Konnektor unter `{{ fact:mcp.url }}` hinzu oder fügen Sie es in ChatGPT hinzu, und autorisieren Sie dann einen Arbeitsbereich auf dem Zustimmungsbildschirm von Relaticle. Der Konnektor handelt in diesem Arbeitsbereich in Ihrem Namen und ändert Einträge direkt, ohne Genehmigungskarte, und er verbraucht nie KI-Credits.

## Claude und Claude Desktop

Claude im Web und die Desktop-App Claude Desktop teilen sich dieselben Konnektoren.

::::steps
1. Öffnen Sie in Claude das **Connectors directory**, wählen Sie **Add** und dann **Add custom connector**.
2. Geben Sie `Relaticle` als Namen und `{{ fact:mcp.url }}` als URL ein. Klicken Sie auf **Continue** und dann auf **Add**.
3. Klicken Sie auf **Connect**. Claude öffnet den Zustimmungsbildschirm von Relaticle, wo Sie sich anmelden, falls Sie es noch nicht sind.
4. Wenn Sie mehreren Arbeitsbereichen angehören, wählen Sie zuerst unter **Welcher Arbeitsbereich?** einen aus. Klicken Sie dann auf **Autorisieren**.
::::

In einem Team- oder Enterprise-Tarif von Claude fügt ein Inhaber den Konnektor unter **Organization settings > Connectors** hinzu, und jedes Mitglied klickt danach auf **Connect**. Die Datei `claude_desktop_config.json` von Claude Desktop ist für lokale Server gedacht, fügen Sie Relaticle daher als Konnektor hinzu, wie Anthropics Anleitung zum [Hinzufügen eines Konnektors per URL](https://claude.com/docs/connectors/custom/add-unlisted) beschreibt.

## ChatGPT

::::steps
1. {{ fact:mcp.chatgpt_install }}
2. Klicken Sie auf **Connect**. ChatGPT öffnet den Zustimmungsbildschirm von Relaticle, wo Sie sich anmelden, falls Sie es noch nicht sind.
3. Wenn Sie mehreren Arbeitsbereichen angehören, wählen Sie zuerst unter **Welcher Arbeitsbereich?** einen aus. Klicken Sie dann auf **Autorisieren**.
4. Erwähnen Sie in einem Chat **@Relaticle** oder wählen Sie es über **+** aus und fragen Sie dann, zum Beispiel „was steht diesen Monat in meiner Pipeline?“.
::::

## Was der Zustimmungsbildschirm gewährt

Der Bildschirm listet, was der Konnektor tun darf, und die Liste folgt Ihrer Rolle in dem gewählten Arbeitsbereich: Einträge lesen und durchsuchen, sie erstellen, aktualisieren und löschen und, wo E-Mail aktiv ist, E-Mails lesen, entwerfen und senden. Er erreicht weder Ihre anderen Arbeitsbereiche noch die Mitglieder des Arbeitsbereichs, die Abrechnung oder Ihre Kontoeinstellungen.

## Verbindungen ansehen und widerrufen

::::steps
1. Öffnen Sie **Zugriffstoken** über Ihr Avatar-Menü.
2. Suchen Sie den Assistenten unter **KI-Konnektoren**. Jede Zeile zeigt den gebundenen Arbeitsbereich und die aktiven Token.
3. Klicken Sie auf **Widerrufen** und dann auf **Bestätigen**.
::::

![Die Liste der KI-Konnektoren mit Claude und ChatGPT, beide an Northwind gebunden, je ein aktives Token und eine Schaltfläche zum Widerrufen pro Zeile](/help-assets/ai-assistant/connect-claude-or-chatgpt-1.png)

Das Widerrufen entzieht dem Assistenten sofort den Zugriff. E-Mails, die er eingeplant hat und die noch nicht verschickt wurden, landen im Postausgang unter **Fehlgeschlagen**, wo Sie sie mit **Wiederholen** selbst senden können. Sie können jederzeit erneut verbinden.

## Grenzen und was nicht geht

| Grenze | Details |
|---|---|
| Arbeitsbereiche | Einer pro Konnektor. Zum Wechseln widerrufen Sie ihn und verbinden erneut |
| Pausierte Arbeitsbereiche | Lassen sich auf dem Zustimmungsbildschirm erst wieder wählen, wenn der Arbeitsbereich erneut abonniert ist |
| Prüfung vor dem Schreiben | Keine in Relaticle. Änderungen gelten sofort, verlassen Sie sich also auf die Bestätigungen Ihres Assistenten |
| KI-Credits | Ihr Assistent verbraucht keine. Ein [KI-Text in einer Sequenz](/de/help/sequences/create-a-sequence#ki-einen-teil-der-e-mail-schreiben-lassen) verbraucht 1 Credit, auch wenn Ihr Assistent die Person aufgenommen hat |
| Angemeldet bleiben | Der Zugriff erneuert sich im Hintergrund. Den Zustimmungsbildschirm sehen Sie erst wieder, wenn Sie widerrufen und neu verbinden oder den Zugriff {{ fact:mcp.refresh_token_days }} Tage lang nicht genutzt haben |
| Andere KI-Tools | Jeder Client des MCP-Servers kann dieselbe URL nutzen, mit einem persönlichen Zugriffstoken, wenn ihm dieser Anmeldeablauf fehlt. Siehe [Relaticle zu Claude Code hinzufügen](/de/developers/mcp/claude-code), [Relaticle zu Cursor hinzufügen](/de/developers/mcp/cursor), [Relaticle zu VS Code hinzufügen](/de/developers/mcp/vs-code) und [Relaticle per Token zu MCP-Clients hinzufügen](/de/developers/mcp/any-mcp-client). Selbst gehostete Installationen behandelt der [Leitfaden zum MCP-Server](/de/developers/mcp) |
