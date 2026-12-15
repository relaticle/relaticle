---
title: Aggiungere Relaticle a VS Code
description: Aggiungi il server MCP di Relaticle a VS Code per Copilot, con un header che legge il tuo token di accesso da una variabile d'ambiente della tua macchina.
order: 4
updated: "2026-12-06"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/cursor]
source: ac23ef066227
---

In VS Code, esegui **MCP: Add Server**, scegli **HTTP**, inserisci `{{ fact:mcp.url }}` e salvalo in **Copilot Global**, poi aggiungi un header `Authorization` che legge un token di accesso personale dal tuo ambiente. Da quel momento Copilot può usare i tool di Relaticle in qualsiasi progetto apri su quella macchina.

## Aggiungere il server

::::steps
1. Crea un token per lo spazio di lavoro, come descritto in [Creare un token](/it/developers/rest-api/authentication#crea-un-token), con le autorizzazioni di cui l'agente ha bisogno.
2. Mettilo in una variabile d'ambiente sulla macchina che esegue VS Code, ad esempio nel profilo della tua shell:

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. Nella vista chat, seleziona **Copilot** nel menu a tendina **Session Target**.
4. Apri la Command Palette ed esegui **MCP: Add Server**. Scegli **HTTP** e inserisci `{{ fact:mcp.url }}`.
5. Inserisci `relaticle` come ID del server, poi seleziona **Global** e **Copilot Global**. Se **Copilot Global** non compare, controlla i [requisiti dell'harness Copilot](https://code.visualstudio.com/docs/agents/run/agent-harnesses#_copilot): devi aver effettuato l'accesso a GitHub con accesso a Copilot, e una policy dell'organizzazione può limitarlo.
6. Nel modulo di configurazione del server, aggiungi l'header `Authorization` con il valore `Bearer ${RELATICLE_TOKEN}`. Approva il server quando VS Code ti chiede se ti fidi.
::::

La voce salvata in `~/.copilot/mcp-config.json` è fatta così:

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

`"tools": ["*"]` rende disponibile ogni tool di Relaticle, e Copilot chiede comunque prima di eseguirne uno. Per verificare la connessione, chiedi a Copilot qualcosa a cui solo Relaticle può rispondere, come "usa Relaticle per elencare le mie aziende", ed espandi la chiamata al tool nella risposta.

## Condividere il server con un workspace

Per dare lo stesso server a chiunque apra un repository, metti la stessa voce `mcpServers` in `.mcp.json` nella radice del workspace e fanne il commit. Ogni persona imposta `RELATICLE_TOKEN` con un proprio token. VS Code propone questo file in **MCP: Add Server** finché l'impostazione `chat.mcp.workspaceRootConfig.enabled` è attiva.

## Limiti e cosa non può fare

| Limite | Dettaglio |
|---|---|
| Spazi di lavoro | Uno per token. Aggiungi una seconda voce con un altro nome e un altro token per raggiungere un altro spazio di lavoro |
| Revisione prima della scrittura | Nessuna in Relaticle. Le modifiche si applicano appena Copilot chiama un tool |
| Autorizzazioni del token | Un tool per cui il token non ha l'autorizzazione restituisce `Invalid ability provided.` |
| Richieste | {{ fact:mcp.limits }} richieste ai tool MCP al minuto per ogni utente |
| Formato della variabile | Scrivi `${RELATICLE_TOKEN}` con le parentesi graffe. VS Code legge un `$RELATICLE_TOKEN` senza graffe come testo semplice |
| Configurazioni precedenti | `.vscode/mcp.json` con un oggetto `servers` appartiene all'harness Local di VS Code, che VS Code rimuove a febbraio 2027 |
| Installazioni self-hosted | Usa l'URL della tua installazione, come `https://crm.example.com/mcp` |
