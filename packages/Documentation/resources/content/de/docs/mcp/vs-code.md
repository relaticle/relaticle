---
title: Relaticle zu VS Code hinzufügen
description: Fügen Sie den MCP-Server von Relaticle für Copilot zu VS Code hinzu, mit einem Header, der Ihr Zugriffstoken aus einer Umgebungsvariable Ihres Rechners liest.
order: 4
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/cursor]
source: 22547f403835
---

Führen Sie in VS Code **MCP: Add Server** aus, wählen Sie **HTTP**, geben Sie `{{ fact:mcp.url }}` ein und speichern Sie unter **Copilot Global**, dann fügen Sie einen `Authorization`-Header hinzu, der ein persönliches Zugriffstoken aus Ihrer Umgebung liest. Copilot kann die Tools von Relaticle danach in jedem Projekt nutzen, das Sie auf diesem Rechner öffnen.

## Den Server hinzufügen

::::steps
1. Erstellen Sie ein Token für den Arbeitsbereich, wie [Persönliches Zugriffstoken erstellen](/de/developers/mcp#persönliches-zugriffstoken-erstellen) beschreibt, mit den Berechtigungen, die der Agent braucht.
2. Speichern Sie es auf dem Rechner, auf dem VS Code läuft, in einer Umgebungsvariable, zum Beispiel in Ihrem Shell-Profil:

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. Wählen Sie in der Chat-Ansicht im Dropdown **Session Target** den Eintrag **Copilot**.
4. Öffnen Sie die Befehlspalette und führen Sie **MCP: Add Server** aus. Wählen Sie **HTTP** und geben Sie `{{ fact:mcp.url }}` ein.
5. Geben Sie `relaticle` als Server-ID ein und wählen Sie dann **Global** und **Copilot Global**. Wird **Copilot Global** nicht angeboten, prüfen Sie die [Anforderungen des Copilot-Harness](https://code.visualstudio.com/docs/agents/run/agent-harnesses#_copilot): Sie müssen bei GitHub mit Copilot-Zugriff angemeldet sein, und eine Organisationsrichtlinie kann die Option einschränken.
6. Fügen Sie im Konfigurationsformular des Servers den Header `Authorization` mit dem Wert `Bearer ${RELATICLE_TOKEN}` hinzu. Genehmigen Sie den Server, wenn VS Code Sie fragt, ob Sie ihm vertrauen.
::::

Der gespeicherte Eintrag in `~/.copilot/mcp-config.json` sieht so aus:

```json
{
  "mcpServers": {
    "relaticle": {
      "type": "http",
      "url": "https://mcp.relaticle.com",
      "headers": {
        "Authorization": "Bearer ${RELATICLE_TOKEN}"
      },
      "tools": ["*"]
    }
  }
}
```

`"tools": ["*"]` stellt jedes Tool von Relaticle bereit, und Copilot fragt trotzdem, bevor es eines ausführt. Um die Verbindung zu prüfen, fragen Sie Copilot etwas, das nur Relaticle beantworten kann, etwa „nutze Relaticle, um meine Unternehmen aufzulisten“, und klappen Sie den Tool-Aufruf in der Antwort auf.

## Den Server mit einem Workspace teilen

Damit alle, die ein Repository öffnen, denselben Server erhalten, legen Sie denselben `mcpServers`-Eintrag in `.mcp.json` im Stammverzeichnis des Workspace ab und committen ihn. Jede Person setzt `RELATICLE_TOKEN` mit ihrem eigenen Token. VS Code bietet diese Datei in **MCP: Add Server** an, solange die Einstellung `chat.mcp.workspaceRootConfig.enabled` aktiv ist.

## Limits und was nicht geht

| Limit | Detail |
|---|---|
| Arbeitsbereiche | Einer pro Token. Für einen weiteren Arbeitsbereich fügen Sie einen zweiten Eintrag mit anderem Namen und Token hinzu |
| Prüfung vor dem Schreiben | Keine in Relaticle. Änderungen gelten, sobald Copilot ein Tool aufruft |
| Token-Berechtigungen | Ein Tool, für das dem Token die Berechtigung fehlt, liefert `Invalid ability provided.` |
| Anfragen | {{ fact:mcp.limits }} MCP-Tool-Anfragen pro Minute und Benutzer |
| Variablenformat | Schreiben Sie `${RELATICLE_TOKEN}` mit geschweiften Klammern. VS Code liest ein bloßes `$RELATICLE_TOKEN` als Text |
| Ältere Konfigurationen | `.vscode/mcp.json` mit einem `servers`-Objekt gehört zum Local Harness von VS Code, den VS Code im Februar 2027 entfernt |
| Selbst gehostete Installationen | Verwenden Sie die URL Ihrer Installation, etwa `https://crm.example.com/mcp` |
