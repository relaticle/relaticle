---
title: Relaticle zu Cursor hinzufügen
description: Fügen Sie den MCP-Server von Relaticle in .cursor/mcp.json zu Cursor hinzu, mit einem Header, der Ihr Zugriffstoken aus einer Umgebungsvariable liest.
order: 3
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/vs-code]
source: fc2cc02078cb
---

Tragen Sie Relaticle in `.cursor/mcp.json` ein, mit der URL `{{ fact:mcp.url }}` und einem `Authorization`-Header, der ein persönliches Zugriffstoken aus Ihrer Umgebung liest. Cursor lädt die Tools von Relaticle, sobald Sie den neuen Server genehmigen.

## Den Server hinzufügen

::::steps
1. Erstellen Sie ein Token für den Arbeitsbereich, wie [Persönliches Zugriffstoken erstellen](/de/developers/mcp#persönliches-zugriffstoken-erstellen) beschreibt, mit den Berechtigungen, die der Agent braucht.
2. Speichern Sie es in Ihrem Shell-Profil in einer Umgebungsvariable, damit Cursor es lesen kann:

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. Erstellen Sie `.cursor/mcp.json` in Ihrem Projekt, oder `~/.cursor/mcp.json`, um Relaticle in jedem Projekt zu nutzen:

   ```json
   {
     "mcpServers": {
       "relaticle": {
         "url": "https://mcp.relaticle.com",
         "headers": {
           "Authorization": "Bearer ${env:RELATICLE_TOKEN}"
         }
       }
     }
   }
   ```

4. Genehmigen Sie den Server, wenn Cursor fragt. Im Terminal genehmigt `cursor-agent mcp enable relaticle` ihn.
5. Prüfen Sie die Verbindung mit `cursor-agent mcp list`. Es zeigt `relaticle: ready`, und `cursor-agent mcp list-tools relaticle` listet die Tools.
::::

Cursor löst `${env:NAME}` in `url` und `headers` auf. Ein entfernter Server kann keine `envFile` lesen, daher muss die Variable in der Umgebung gesetzt sein, aus der Cursor startet. Ist das Token falsch oder abgelaufen, zeigt `cursor-agent mcp list` `relaticle: requires_authentication`.

## Über die Cursor-CLI anmelden

Die Cursor-CLI kann sich statt mit einem Token auf dem Zustimmungsbildschirm von Relaticle anmelden. Lassen Sie `headers` weg und führen Sie `cursor-agent mcp login relaticle` aus. Der Browser öffnet **Cursor autorisieren**, wo Sie den Arbeitsbereich wählen und auf **Autorisieren** klicken.

## Limits und was nicht geht

| Limit | Detail |
|---|---|
| Arbeitsbereiche | Einer pro Token oder Anmeldung. Für einen weiteren Arbeitsbereich fügen Sie einen zweiten Eintrag mit anderem Namen und Token hinzu |
| Prüfung vor dem Schreiben | Keine in Relaticle. Änderungen gelten, sobald Cursor ein Tool aufruft |
| Token-Berechtigungen | Ein Tool, für das dem Token die Berechtigung fehlt, liefert `Invalid ability provided.` |
| Anfragen | {{ fact:mcp.limits }} MCP-Tool-Anfragen pro Minute und Benutzer |
| Geteilte Projekte | Behalten Sie das Token in der Umgebungsvariable. Ein in `.cursor/mcp.json` geschriebenes Token wandert mit der Datei |
| Selbst gehostete Installationen | Verwenden Sie die URL Ihrer Installation, etwa `https://crm.example.com/mcp` |
