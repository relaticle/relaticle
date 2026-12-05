---
title: KI-Agenten mit dem MCP-Server verbinden
description: Mit dem MCP-Server von Relaticle lesen und ändern KI-Agenten die Einträge eines Arbeitsbereichs. Sie melden sich per Zustimmungsbildschirm oder Token an.
order: 1
updated: "2026-12-04"
related: [docs/mcp/reference, help/ai-assistant/connect-claude-or-chatgpt, docs/mcp/any-mcp-client]
source: e732ee3c004a
---

Über den MCP-Server von Relaticle unter `{{ fact:mcp.url }}` sucht, erstellt, aktualisiert und löscht ein KI-Agent die Unternehmen, Personen, Verkaufschancen, Aufgaben und Notizen eines Arbeitsbereichs. Claude, ChatGPT und Claude Code können sich auf dem Zustimmungsbildschirm von Relaticle anmelden, und ein Client, der einen Header senden kann, verbindet sich mit einem persönlichen Zugriffstoken.

## Ihren Client wählen

| Client | Anmeldung | Einrichtung |
|---|---|---|
| Claude, Claude Desktop | Zustimmungsbildschirm | [Claude oder ChatGPT verbinden](/de/help/ai-assistant/connect-claude-or-chatgpt) |
| ChatGPT | Zustimmungsbildschirm | [Claude oder ChatGPT verbinden](/de/help/ai-assistant/connect-claude-or-chatgpt) |
| Claude Code | Zustimmungsbildschirm oder Token | [Relaticle zu Claude Code hinzufügen](/de/developers/mcp/claude-code) |
| Cursor | Token | [Relaticle zu Cursor hinzufügen](/de/developers/mcp/cursor) |
| VS Code | Token | [Relaticle zu VS Code hinzufügen](/de/developers/mcp/vs-code) |
| Ein Laravel-Agent für Slack oder Telegram | Token | [CRM-Agent mit Laravel Agent Kit bauen](/de/developers/mcp/laravel-agent-kit) |
| Jeder andere MCP-Client | Token | [Relaticle per Token zu MCP-Clients hinzufügen](/de/developers/mcp/any-mcp-client) |

Die [Referenz](/de/developers/mcp/reference) führt jedes Tool auf, dazu die Filtersprache der Listen-Tools, die Schema-Ressourcen und die Schritte zur Fehlerbehebung.

## Was ein Agent tun kann

- Über alle Eintragstypen suchen und einen Eintrag mit seinen Beziehungen abrufen
- Unternehmen, Personen, Verkaufschancen, Aufgaben und Notizen auflisten, erstellen, aktualisieren und löschen, einschließlich ihrer benutzerdefinierten Attribute
- Aufgaben und Notizen mit Unternehmen, Personen und Verkaufschancen verknüpfen
- Das Schema jedes Eintragstyps, eine Zusammenfassung des Arbeitsbereichs und seine letzten Aktivitäten lesen
- Eine Datei in den Rich-Text-Inhalt eines Eintrags hochladen
- E-Mails lesen, entwerfen und senden, bei einer Verbindung mit E-Mail-Zugriff

Schreibvorgänge gelten, sobald sie ankommen. Die Genehmigungskarte gehört zu Rela, dem integrierten KI-Assistenten, deshalb verlässt sich ein MCP-Client auf seine eigenen Bestätigungsabfragen. Eine gesendete E-Mail ist die einzige Ausnahme: Sie wird zuerst zurückgehalten, und Sie können sie in Relaticle oder über den Agenten abbrechen. {{ fact:mcp.email }}

## Persönliches Zugriffstoken erstellen

Ein Token erreicht einen Arbeitsbereich und handelt als Sie, mit Ihrer Rolle in diesem Arbeitsbereich und den Berechtigungen, die Sie aktivieren.

::::steps
1. Öffnen Sie in Relaticle Ihr Avatar-Menü und wählen Sie **Zugriffstoken**.
2. Geben Sie unter **Zugriffstoken erstellen** einen **Tokennamen** ein und wählen Sie den **Arbeitsbereich**.
3. Wählen Sie einen **Ablauf**. Standard ist **180 Tage**, und **Kein Ablauf** steht ebenfalls zur Wahl.
4. Lassen Sie unter **Berechtigungen** **Lesen** aktiviert und aktivieren Sie **Erstellen**, **Aktualisieren** oder **Löschen** für das, was der Agent ändern soll. Aktivieren Sie **E-Mails lesen**, **E-Mails entwerfen** oder **E-Mails senden** nur für einen Agenten, der E-Mails bearbeitet.
5. Klicken Sie auf **Erstellen** und kopieren Sie das Token aus dem Fenster **Zugriffstoken**. Relaticle zeigt es nur einmal an.
::::

Der Client sendet das Token bei jeder Anfrage als `Authorization: Bearer YOUR_TOKEN`. Ein Token ohne E-Mail-Berechtigungen sieht die E-Mail-Tools nicht, und ein Tool, für das dem Token die Berechtigung fehlt, liefert `Invalid ability provided.` Die [Referenz](/de/developers/mcp/reference) führt jedes Tool auf.

## Mit OAuth anmelden

Clients mit OAuth-2.1-Unterstützung brauchen nur die Server-URL. Eine Anfrage ohne Token erhält HTTP 401 mit einem `WWW-Authenticate`-Header, dessen `resource_metadata` die Metadatenadresse des Servers nennt. Bei einem Server im Stammverzeichnis der Domain, etwa `https://mcp.relaticle.com`, ist das `/.well-known/oauth-protected-resource`. Bei einem Server unter `/mcp` ist es `/.well-known/oauth-protected-resource/mcp`. Die Metadaten des Autorisierungsservers liegen in beiden Fällen unter `/.well-known/oauth-authorization-server` auf derselben Domain.

- Der Client registriert sich per Dynamic Client Registration (RFC 7591) und nutzt PKCE mit `S256`.
- Die Anmeldung akzeptiert eine feste Liste von Rücksprungadressen. Dazu gehören Claude, ChatGPT und Clients, die auf `localhost` lauschen, etwa Claude Code. Ein Client außerhalb dieser Liste verbindet sich mit einem Token.
- Ein Parameter `resource` (RFC 8707) muss diesen Server nennen, sonst wird die Anfrage mit `invalid_target` abgelehnt.
- Auf dem Zustimmungsbildschirm wählen Sie einen Arbeitsbereich und klicken auf **Autorisieren**. Um später den Arbeitsbereich zu wechseln, widerrufen Sie den Konnektor und verbinden ihn neu. Ein pausierter Arbeitsbereich lässt sich erst wieder wählen, wenn er erneut abonniert ist.
- Der Bildschirm listet, was der Konnektor darf, und die Liste folgt Ihrer Rolle in diesem Arbeitsbereich. Jeder Tool-Aufruf prüft Ihre Rolle erneut, daher gilt eine Rollenänderung auch für früher hinzugefügte Konnektoren.
- Zugriffstoken gelten 30 Tage, Aktualisierungstoken 90 Tage. Clients erneuern sie im Hintergrund.

Konnektoren erscheinen unter **Zugriffstoken**, **KI-Konnektoren**, wo **Widerrufen** ihren Zugriff sofort beendet. [Claude oder ChatGPT verbinden](/de/help/ai-assistant/connect-claude-or-chatgpt) führt durch den Zustimmungsbildschirm und das Widerrufen.

## Selbst gehostete Installationen

Eine selbst gehostete Installation stellt den MCP-Server unter `/mcp` auf ihrer eigenen Domain bereit, etwa `https://crm.example.com/mcp`. Ist `MCP_DOMAIN` gesetzt, stellt sie ihn stattdessen im Stammverzeichnis dieser Domain bereit. Verwenden Sie diese URL in den Codebeispielen dieser Seiten anstelle von `https://mcp.relaticle.com`.

## Limits und was nicht geht

| Limit | Detail |
|---|---|
| Arbeitsbereiche | Einer pro Token oder Konnektor |
| Prüfung vor dem Schreiben | Keine in Relaticle. Änderungen gelten sofort |
| Anfragen | {{ fact:mcp.limits }} MCP-Tool-Anfragen pro Minute und Benutzer. Bei Relaticle Cloud erhöhen Tarife mit höheren API-Limits das Limit um denselben Faktor |
| Limits der REST-API | Gelten nicht. Der MCP-Server hat sein eigenes Limit |
| Meetings | Über MCP nicht verfügbar |
| KI-Credits | Werden nie verbraucht. Credits gelten nur für Rela |
