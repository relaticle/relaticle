---
title: Relaticle per Token zu MCP-Clients hinzufügen
description: Verbinden Sie jeden MCP-Client über Streamable HTTP mit Relaticle, indem Sie ein Zugriffstoken als Bearer-Token senden, und testen Sie die Verbindung mit curl.
order: 5
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/rest-api/overview]
source: 5a42312ed38a
---

Richten Sie den Client über Streamable HTTP auf `https://mcp.relaticle.com` aus und senden Sie bei jeder Anfrage ein persönliches Zugriffstoken als `Authorization: Bearer YOUR_TOKEN`. Das Token erreicht den einen Arbeitsbereich, den Sie beim Erstellen gewählt haben, mit den Berechtigungen, die Sie aktiviert haben.

## Verbindungseinstellungen

| Einstellung | Wert |
|---|---|
| URL | `https://mcp.relaticle.com`, oder `/mcp` auf Ihrer eigenen Domain bei einer selbst gehosteten Installation |
| Transport | Streamable HTTP. Manche Clients nennen es `http` oder `streamable-http` |
| Header | `Authorization: Bearer YOUR_TOKEN` |
| Sitzungen | Nicht nötig. Jede Anfrage steht für sich |

## Verbinden und testen

::::steps
1. Erstellen Sie ein Token für den Arbeitsbereich, wie [Persönliches Zugriffstoken erstellen](/de/developers/mcp#persönliches-zugriffstoken-erstellen) beschreibt, mit den Berechtigungen, die der Agent braucht.
2. Tragen Sie URL und Header in die MCP-Einstellungen Ihres Clients ein. Bewahren Sie das Token in einer Umgebungsvariable oder im Geheimnisspeicher des Clients auf, nicht in einer geteilten Datei.
3. Testen Sie das Token im Terminal. Diese Anfrage listet die Tools, die es erreicht:

   ```bash
   curl https://mcp.relaticle.com \
     -H 'Content-Type: application/json' \
     -H 'Accept: application/json, text/event-stream' \
     -H "Authorization: Bearer $RELATICLE_TOKEN" \
     -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
   ```

4. Lesen Sie die Antwort. Ein gültiges Token liefert eine `tools`-Liste, bei einem Token ohne E-Mail-Berechtigungen {{ fact:mcp.tool_count_without_email }} Tools lang.
::::

Ein falsches, abgelaufenes oder gelöschtes Token liefert HTTP 401 mit `{"message":"Unauthenticated."}` und einem `WWW-Authenticate`-Header, der auf die OAuth-Metadaten des Servers zeigt. Ein Tool, für das dem Token die Berechtigung fehlt, liefert `Invalid ability provided.` als Fehlerergebnis.

## Clients, die sich nur per OAuth anmelden

Ein Client, der keinen Header senden kann, braucht stattdessen die OAuth-Anmeldung von Relaticle. Sie funktioniert, wenn der Client Dynamic Client Registration unterstützt und zu einer Adresse zurückkehrt, die Relaticle akzeptiert, etwa `localhost`. [Mit OAuth anmelden](/de/developers/mcp#mit-oauth-anmelden) nennt die Details.

## Limits und was nicht geht

| Limit | Detail |
|---|---|
| Arbeitsbereiche | Einer pro Token |
| Gültigkeit des Tokens | Sie wählen 1 Tag bis 1 Jahr oder ohne Ablaufdatum. Standard sind 180 Tage |
| Prüfung vor dem Schreiben | Keine in Relaticle. Änderungen gelten, sobald der Client ein Tool aufruft |
| Anfragen | 120 MCP-Tool-Anfragen pro Minute und Benutzer |
| Transporte | Nur Streamable HTTP. Relaticle betreibt keinen lokalen stdio-Server |
