---
title: Relaticle zu Claude Code hinzufügen
description: Fügen Sie den MCP-Server von Relaticle mit einem Befehl zu Claude Code hinzu und melden Sie sich per Zustimmungsbildschirm oder mit einem Token im Header an.
order: 2
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/cursor]
source: 0aa9762697e3
---

Führen Sie `claude mcp add relaticle --transport http {{ fact:mcp.url }}` aus und dann `claude mcp login relaticle`, um sich auf dem Zustimmungsbildschirm von Relaticle anzumelden und einen Arbeitsbereich zu wählen. Ohne Browser übergeben Sie beim Hinzufügen ein persönliches Zugriffstoken in einem `Authorization`-Header.

## Auf dem Zustimmungsbildschirm anmelden

::::steps
1. Fügen Sie den Server hinzu:

   ```bash
   claude mcp add relaticle --transport http https://mcp.relaticle.com
   ```

   `claude mcp list` zeigt jetzt `relaticle` mit `Needs authentication`.
2. Melden Sie sich an:

   ```bash
   claude mcp login relaticle
   ```

   Ihr Browser öffnet den Zustimmungsbildschirm von Relaticle, **Claude Code (relaticle) autorisieren**.
3. Wählen Sie den Arbeitsbereich und klicken Sie auf **Autorisieren**. Das Terminal gibt `Authenticated with "relaticle".` aus.
::::

Sie können sich auch über `/mcp` in einer Claude-Code-Sitzung anmelden. Claude Code speichert die Anmeldung selbst, daher enthält seine Konfiguration nur die Server-URL. Auf einem Rechner ohne Browser, etwa über SSH, gibt `claude mcp login relaticle` stattdessen die Anmeldeadresse aus, und `--no-browser` erzwingt das. Öffnen Sie die Adresse auf Ihrem lokalen Rechner und fügen Sie dann die vollständige Weiterleitungs-URL aus der Adressleiste Ihres Browsers an der Eingabeaufforderung ein. Für das Einfügen braucht der Befehl ein interaktives Terminal. Verbinden Sie sich deshalb mit `ssh -t`.

## Ein persönliches Zugriffstoken verwenden

::::steps
1. Erstellen Sie ein Token für den Arbeitsbereich, wie [Persönliches Zugriffstoken erstellen](/de/developers/mcp#persönliches-zugriffstoken-erstellen) beschreibt, mit den Berechtigungen, die der Agent braucht.
2. Speichern Sie es in einer Umgebungsvariable, zum Beispiel in Ihrem Shell-Profil:

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. Fügen Sie den Server mit einem Header hinzu, der die Variable liest. Die einfachen Anführungszeichen lassen `${RELATICLE_TOKEN}` unverändert, sodass Claude Code das Token bei jeder Verbindung liest:

   ```bash
   claude mcp add relaticle --transport http https://mcp.relaticle.com \
     --header 'Authorization: Bearer ${RELATICLE_TOKEN}'
   ```

4. Führen Sie `claude mcp list` aus. Es zeigt `relaticle: {{ fact:mcp.url }} (HTTP) - ✔ Connected`.
::::

Ist die Variable nicht gesetzt, warnt `claude mcp list` mit `Missing environment variables: RELATICLE_TOKEN`. Ist das Token falsch oder abgelaufen, zeigt es `Server rejected the configured Authorization header (HTTP 401)`. Mit gesetztem Header greift Claude Code nicht auf den Zustimmungsbildschirm zurück.

## Wählen, wo der Server gespeichert wird

| Bereich | Flag | Geladen in | Gespeichert in |
|---|---|---|---|
| Local | keins, der Standard | Diesem Projekt, nur für Sie | `~/.claude.json` |
| Project | `--scope project` | Diesem Projekt, für alle, die es klonen | `.mcp.json` im Stammverzeichnis des Repositorys |
| User | `--scope user` | Allen Ihren Projekten | `~/.claude.json` |

Ein Server in `.mcp.json` wartet als `Pending approval`, bis jede Person ihn in einer Claude-Code-Sitzung genehmigt. Behalten Sie das Token in der Umgebungsvariable, nie in der Datei: Ein in den Header getipptes Token wird im Klartext gespeichert.

## Limits und was nicht geht

| Limit | Detail |
|---|---|
| Arbeitsbereiche | Einer pro Anmeldung oder Token. Für einen zweiten Arbeitsbereich fügen Sie den Server erneut unter einem anderen Namen mit einem Token für diesen Arbeitsbereich hinzu |
| Prüfung vor dem Schreiben | Keine in Relaticle. Änderungen gelten, sobald Claude Code ein Tool aufruft |
| Token-Berechtigungen | Ein Tool, für das dem Token die Berechtigung fehlt, liefert `Invalid ability provided.` |
| Anfragen | {{ fact:mcp.limits }} MCP-Tool-Anfragen pro Minute und Benutzer |
| Selbst gehostete Installationen | Verwenden Sie die URL Ihrer Installation, etwa `https://crm.example.com/mcp` |
