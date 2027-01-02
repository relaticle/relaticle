---
title: Collegare un agente IA al server MCP
description: Con il server MCP di Relaticle gli agenti IA leggono e modificano i record di uno spazio di lavoro. Accedono dalla schermata di consenso o con un token.
order: 1
updated: "2026-12-25"
related: [docs/mcp/reference, help/ai-assistant/connect-claude-or-chatgpt, docs/mcp/any-mcp-client]
source: 6f3f5898fbb3
---

Il server MCP di Relaticle su `{{ fact:mcp.url }}` permette a un agente IA di cercare, creare, aggiornare ed eliminare aziende, persone, opportunità, attività e note di uno spazio di lavoro. Claude, ChatGPT e Claude Code accedono dalla schermata di consenso, mentre un client che può inviare un header usa un token di accesso personale.

## Scegli il tuo client

| Client | Come accede | Configurazione |
|---|---|---|
| Claude, Claude Desktop | Schermata di consenso | [Collegare Claude o ChatGPT](/it/help/ai-assistant/connect-claude-or-chatgpt) |
| ChatGPT | Schermata di consenso | [Collegare Claude o ChatGPT](/it/help/ai-assistant/connect-claude-or-chatgpt) |
| Claude Code | Schermata di consenso o token | [Aggiungere Relaticle a Claude Code](/it/developers/mcp/claude-code) |
| Cursor | Token | [Aggiungere Relaticle a Cursor](/it/developers/mcp/cursor) |
| VS Code | Token | [Aggiungere Relaticle a VS Code](/it/developers/mcp/vs-code) |
| Un agente Laravel per Slack o Telegram | Token | [Creare un agente CRM con Laravel Agent Kit](/it/developers/mcp/laravel-agent-kit) |
| Qualsiasi altro client MCP | Token | [Aggiungere Relaticle a qualsiasi client MCP con un token](/it/developers/mcp/any-mcp-client) |

Il [riferimento](/it/developers/mcp/reference) elenca ogni tool, il linguaggio dei filtri dei tool di elenco, le risorse di schema e i passaggi per risolvere i problemi.

## Cosa può fare un agente

- Cercare in tutti i tipi di record e recuperare un record con le sue relazioni
- Elencare, creare, aggiornare ed eliminare aziende, persone, opportunità, attività e note, compresi i loro attributi personalizzati
- Collegare attività e note ad aziende, persone e opportunità
- Leggere lo schema di ogni tipo di record, un riepilogo dello spazio di lavoro e la sua attività recente
- Caricare un file nel testo formattato di un record
- Leggere, scrivere in bozza e inviare email, su una connessione a cui è stato dato l'accesso alle email

Le scritture si applicano appena arrivano. Il riquadro di approvazione appartiene a Rela, l'assistente IA integrato, quindi un client MCP si affida alle proprie richieste di conferma. L'unica eccezione è un'email inviata: viene prima trattenuta e puoi annullarla in Relaticle o tramite l'agente. {{ fact:mcp.email }}

## Crea un token di accesso personale

Un token raggiunge un solo spazio di lavoro e agisce come te, con il tuo ruolo in quello spazio di lavoro e le autorizzazioni che selezioni. Crealo come descritto in [Creare un token](/it/developers/rest-api/authentication#crea-un-token) e seleziona le autorizzazioni email solo per un agente che gestisce le email.

Il client invia il token come `Authorization: Bearer YOUR_TOKEN` a ogni richiesta. Un token senza autorizzazioni email non vede i tool email, e un tool per cui il token non ha l'autorizzazione restituisce `Invalid ability provided.` Il [riferimento](/it/developers/mcp/reference) elenca ogni tool.

## Accedere con OAuth

I client che supportano OAuth 2.1 hanno bisogno solo dell'URL del server. Una richiesta senza token riceve HTTP 401 con un header `WWW-Authenticate` il cui `resource_metadata` indica l'indirizzo dei metadati del server. Per un server alla radice del dominio, come `https://mcp.relaticle.com`, è `/.well-known/oauth-protected-resource`. Per un server su `/mcp`, è `/.well-known/oauth-protected-resource/mcp`. I metadati del server di autorizzazione si trovano in entrambi i casi su `/.well-known/oauth-authorization-server` dello stesso dominio.

- Il client si registra tramite Dynamic Client Registration (RFC 7591) e usa PKCE con `S256`.
- L'accesso accetta un elenco fisso di indirizzi di ritorno, che comprende Claude, ChatGPT e i client in ascolto su `localhost`, come Claude Code. Un client fuori da questo elenco si collega con un token.
- Un parametro `resource` (RFC 8707) deve indicare questo server, altrimenti la richiesta viene rifiutata con `invalid_target`.
- Nella schermata di consenso scegli uno spazio di lavoro e fai clic su **Autorizza**. Per cambiare spazio di lavoro in seguito, revoca il connettore e collegalo di nuovo. Uno spazio di lavoro in pausa non si può scegliere finché non viene riattivato l'abbonamento.
- La schermata elenca cosa può fare il connettore, e l'elenco segue il tuo ruolo in quello spazio di lavoro. Ogni chiamata a un tool ricontrolla il tuo ruolo, quindi un cambio di ruolo vale anche per i connettori aggiunti in precedenza.
- I token di accesso durano 30 giorni e i token di aggiornamento 90 giorni. I client li rinnovano in background.

I connettori compaiono in **Token di accesso**, **Connettori IA**, dove **Revoca** ne interrompe subito l'accesso. [Collegare Claude o ChatGPT](/it/help/ai-assistant/connect-claude-or-chatgpt) spiega passo per passo la schermata di consenso e la revoca.

## Installazioni self-hosted

Un'installazione self-hosted espone il server MCP su `/mcp` del proprio dominio, come `https://crm.example.com/mcp`. Con `MCP_DOMAIN` impostato, lo espone invece alla radice di quel dominio. Usa quell'URL al posto di `https://mcp.relaticle.com` negli esempi di codice di queste pagine.

## Limiti e cosa non può fare

| Limite | Dettaglio |
|---|---|
| Spazi di lavoro | Uno per token o connettore |
| Revisione prima della scrittura | Nessuna in Relaticle. Le modifiche si applicano subito |
| Richieste | {{ fact:mcp.limits }} richieste ai tool MCP al minuto per ogni utente. Su Relaticle Cloud, i piani con limiti API più alti lo aumentano dello stesso fattore |
| Limiti della REST API | Non si applicano. Il server MCP ha un limite proprio |
| Riunioni | Non esposte tramite MCP |
| Crediti IA | Le chiamate ai tool non ne consumano. Un [testo IA in una sequenza](/it/help/sequences/create-a-sequence#fai-scrivere-allia-una-parte-dellemail) ne usa 1 alla scadenza del suo passaggio, anche quando è stato un tool a iscrivere la persona |
