---
title: Collegare un client MCP qualsiasi con un token
description: Collega qualsiasi client MCP a Relaticle via Streamable HTTP inviando un token di accesso personale come bearer token, poi prova la connessione con curl.
order: 5
updated: "2026-12-06"
related: [docs/mcp/overview, docs/mcp/reference, docs/rest-api/overview]
source: c46c807d8283
---

Punta il client su `{{ fact:mcp.url }}` via Streamable HTTP e invia un token di accesso personale come `Authorization: Bearer YOUR_TOKEN` a ogni richiesta. Il token raggiunge l'unico spazio di lavoro che hai scelto quando l'hai creato, con le autorizzazioni che hai selezionato.

## Impostazioni di connessione

| Impostazione | Valore |
|---|---|
| URL | `{{ fact:mcp.url }}` |
| Trasporto | Streamable HTTP. Alcuni client lo chiamano `http` o `streamable-http` |
| Header | `Authorization: Bearer YOUR_TOKEN` |
| Sessioni | Non servono. Ogni richiesta è indipendente |

## Collegare e provare

::::steps
1. Crea un token per lo spazio di lavoro, come descritto in [Creare un token](/it/developers/rest-api/authentication#crea-un-token), con le autorizzazioni di cui l'agente ha bisogno.
2. Inserisci l'URL e l'header nelle impostazioni MCP del tuo client. Tieni il token in una variabile d'ambiente o nell'archivio dei segreti del client, non in un file condiviso.
3. Prova il token da un terminale. Questa richiesta elenca i tool che può raggiungere:

   ```bash
   curl https://mcp.relaticle.com \
     -H 'Content-Type: application/json' \
     -H 'Accept: application/json, text/event-stream' \
     -H "Authorization: Bearer $RELATICLE_TOKEN" \
     -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
   ```

4. Leggi la risposta. Un token valido restituisce un elenco `tools`.
::::

Un token errato, scaduto o eliminato restituisce HTTP 401 con `{"message":"Unauthenticated."}` e un header `WWW-Authenticate` che punta ai metadati OAuth del server. Un tool per cui il token non ha l'autorizzazione restituisce `Invalid ability provided.` come risultato di errore.

## Client che accedono solo con OAuth

Un client che non può inviare un header ha bisogno invece dell'accesso OAuth di Relaticle. Funziona quando il client supporta Dynamic Client Registration e torna a un indirizzo che Relaticle accetta, come `localhost`. [Accedere con OAuth](/it/developers/mcp#accedere-con-oauth) riporta i dettagli.

## Limiti e cosa non può fare

| Limite | Dettaglio |
|---|---|
| Spazi di lavoro | Uno per token |
| Durata del token | Scegli da 1 giorno a 1 anno, oppure nessuna scadenza. Il valore predefinito è 180 giorni |
| Revisione prima della scrittura | Nessuna in Relaticle. Le modifiche si applicano appena il client chiama un tool |
| Richieste | {{ fact:mcp.limits }} richieste ai tool MCP al minuto per ogni utente |
| Trasporti | Solo Streamable HTTP. Relaticle non esegue alcun server stdio locale |
