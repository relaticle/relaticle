---
title: Aggiungere Relaticle a Claude Code
description: Aggiungi il server MCP di Relaticle a Claude Code con un solo comando, poi accedi dalla schermata di consenso o passa un token di accesso in un header.
order: 2
updated: "2026-12-06"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/cursor]
source: dbbe4e3e116c
---

Esegui `claude mcp add relaticle --transport http {{ fact:mcp.url }}`, poi `claude mcp login relaticle` per accedere dalla schermata di consenso di Relaticle e scegliere uno spazio di lavoro. Per evitare il browser, passa un token di accesso personale in un header `Authorization` quando aggiungi il server.

## Accedere dalla schermata di consenso

::::steps
1. Aggiungi il server:

   ```bash
   claude mcp add relaticle --transport http https://mcp.relaticle.com
   ```

   Ora `claude mcp list` mostra `relaticle` con `Needs authentication`.
2. Accedi:

   ```bash
   claude mcp login relaticle
   ```

   Il browser apre la schermata di consenso di Relaticle, **Autorizza Claude Code (relaticle)**.
3. Scegli lo spazio di lavoro e fai clic su **Autorizza**. Il terminale stampa `Authenticated with "relaticle".`
::::

Puoi anche accedere da `/mcp` dentro una sessione di Claude Code. Claude Code conserva l'accesso per conto suo, quindi la sua configurazione contiene solo l'URL del server. Su una macchina senza browser, ad esempio via SSH, `claude mcp login relaticle` stampa invece l'indirizzo di accesso, e `--no-browser` forza questo comportamento. Apri l'indirizzo sulla tua macchina locale, poi incolla al prompt l'URL di reindirizzamento completo dalla barra degli indirizzi del browser. Il passaggio di incolla richiede un terminale interattivo, quindi collegati con `ssh -t`.

## Usare un token di accesso personale

::::steps
1. Crea un token per lo spazio di lavoro, come descritto in [Creare un token](/it/developers/rest-api/authentication#crea-un-token), con le autorizzazioni di cui l'agente ha bisogno.
2. Mettilo in una variabile d'ambiente, ad esempio nel profilo della tua shell:

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. Aggiungi il server con un header che legge la variabile. Gli apici singoli lasciano `${RELATICLE_TOKEN}` così com'è, quindi Claude Code legge il token a ogni connessione:

   ```bash
   claude mcp add relaticle --transport http https://mcp.relaticle.com \
     --header 'Authorization: Bearer ${RELATICLE_TOKEN}'
   ```

4. Esegui `claude mcp list`. Mostra `relaticle: {{ fact:mcp.url }} (HTTP) - ✔ Connected`.
::::

Se la variabile non è impostata, `claude mcp list` avvisa con `Missing environment variables: RELATICLE_TOKEN`. Se il token è errato o scaduto, mostra `Server rejected the configured Authorization header (HTTP 401)`. Con un header impostato, Claude Code non ripiega sulla schermata di consenso.

## Scegliere dove salvare il server

| Ambito | Flag | Si carica in | Salvato in |
|---|---|---|---|
| Local | nessuno, il predefinito | Questo progetto, solo per te | `~/.claude.json` |
| Project | `--scope project` | Questo progetto, per chiunque lo cloni | `.mcp.json` nella radice del repository |
| User | `--scope user` | Tutti i tuoi progetti | `~/.claude.json` |

Un server in `.mcp.json` resta in `Pending approval` finché ogni persona non lo approva in una sessione di Claude Code. Tieni il token nella variabile d'ambiente, mai nel file: un token scritto direttamente nell'header viene salvato in chiaro.

## Limiti e cosa non può fare

| Limite | Dettaglio |
|---|---|
| Spazi di lavoro | Uno per accesso o token. Per raggiungere un secondo spazio di lavoro, aggiungi di nuovo il server con un altro nome e un token per quello spazio di lavoro |
| Revisione prima della scrittura | Nessuna in Relaticle. Le modifiche si applicano appena Claude Code chiama un tool |
| Autorizzazioni del token | Un tool per cui il token non ha l'autorizzazione restituisce `Invalid ability provided.` |
| Richieste | {{ fact:mcp.limits }} richieste ai tool MCP al minuto per ogni utente |
| Installazioni self-hosted | Usa l'URL della tua installazione, come `https://crm.example.com/mcp` |
