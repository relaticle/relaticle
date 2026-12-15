---
title: Aggiungere Relaticle a Cursor
description: Aggiungi il server MCP di Relaticle a Cursor in .cursor/mcp.json con un header che legge il tuo token di accesso da una variabile d'ambiente.
order: 3
updated: "2026-12-06"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/vs-code]
source: a16deb45e5c6
---

Aggiungi Relaticle a `.cursor/mcp.json` con l'URL `{{ fact:mcp.url }}` e un header `Authorization` che legge un token di accesso personale dal tuo ambiente. Cursor carica i tool di Relaticle appena approvi il nuovo server.

## Aggiungere il server

::::steps
1. Crea un token per lo spazio di lavoro, come descritto in [Creare un token](/it/developers/rest-api/authentication#crea-un-token), con le autorizzazioni di cui l'agente ha bisogno.
2. Mettilo in una variabile d'ambiente nel profilo della tua shell, così Cursor può leggerlo:

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. Crea `.cursor/mcp.json` nel tuo progetto, oppure `~/.cursor/mcp.json` per usare Relaticle in ogni progetto:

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

4. Approva il server quando Cursor lo chiede. Dal terminale, `cursor-agent mcp enable relaticle` lo approva.
5. Verifica la connessione con `cursor-agent mcp list`. Mostra `relaticle: ready`, e `cursor-agent mcp list-tools relaticle` elenca i tool.
::::

Cursor risolve `${env:NAME}` in `url` e `headers`. Un server remoto non può leggere un `envFile`, quindi la variabile deve essere impostata nell'ambiente da cui parte Cursor. Se il token è errato o scaduto, `cursor-agent mcp list` mostra `relaticle: requires_authentication`.

## Accedere dalla CLI di Cursor

La CLI di Cursor può accedere dalla schermata di consenso di Relaticle invece di usare un token. Togli `headers`, poi esegui `cursor-agent mcp login relaticle`. Il browser apre **Autorizza Cursor**, dove scegli lo spazio di lavoro e fai clic su **Autorizza**.

## Limiti e cosa non può fare

| Limite | Dettaglio |
|---|---|
| Spazi di lavoro | Uno per token o accesso. Aggiungi una seconda voce con un altro nome e un altro token per raggiungere un altro spazio di lavoro |
| Revisione prima della scrittura | Nessuna in Relaticle. Le modifiche si applicano appena Cursor chiama un tool |
| Autorizzazioni del token | Un tool per cui il token non ha l'autorizzazione restituisce `Invalid ability provided.` |
| Richieste | {{ fact:mcp.limits }} richieste ai tool MCP al minuto per ogni utente |
| Progetti condivisi | Tieni il token nella variabile d'ambiente. Un token scritto in `.cursor/mcp.json` viaggia con il file |
| Installazioni self-hosted | Usa l'URL della tua installazione, come `https://crm.example.com/mcp` |
