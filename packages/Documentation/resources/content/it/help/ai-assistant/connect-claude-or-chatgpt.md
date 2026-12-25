---
title: Collega Claude o ChatGPT a Relaticle
description: Aggiungi Relaticle a Claude o ChatGPT, approva uno spazio di lavoro nella schermata di consenso e il tuo assistente potrà leggere e modificare i record del CRM.
order: 5
updated: "2026-12-25"
related: [docs/mcp/overview, help/ai-assistant/ask-questions-about-your-data, help/ai-assistant/ai-credits-and-limits]
source: '231473800076'
---

Aggiungi Relaticle a Claude come connettore personalizzato all'indirizzo `{{ fact:mcp.url }}`, oppure aggiungilo a ChatGPT, poi autorizza uno spazio di lavoro nella schermata di consenso di Relaticle. Il connettore agisce per tuo conto in quello spazio di lavoro e modifica i record direttamente, senza scheda di approvazione, e non consuma mai crediti IA.

## Claude e Claude Desktop

Claude sul web e l'app Claude Desktop condividono gli stessi connettori.

::::steps
1. In Claude, apri la **Connectors directory**, seleziona **Add**, poi **Add custom connector**.
2. Inserisci `Relaticle` come nome e `{{ fact:mcp.url }}` come URL. Fai clic su **Continue**, poi su **Add**.
3. Fai clic su **Connect**. Claude apre la schermata di consenso di Relaticle, dove accedi se non l'hai già fatto.
4. Se fai parte di più spazi di lavoro, scegline prima uno in **Quale spazio di lavoro?**. Poi fai clic su **Autorizza**.
::::

Con un piano Team o Enterprise di Claude, un Owner aggiunge il connettore in **Organization settings > Connectors**, e poi ogni membro fa clic su **Connect**. Il file `claude_desktop_config.json` di Claude Desktop è pensato per i server locali, quindi aggiungi Relaticle come connettore, come descrive la guida di Anthropic su come [aggiungere un connettore tramite URL](https://claude.com/docs/connectors/custom/add-unlisted).

## ChatGPT

::::steps
1. {{ fact:mcp.chatgpt_install }}
2. Fai clic su **Connect**. ChatGPT apre la schermata di consenso di Relaticle, dove accedi se non l'hai già fatto.
3. Se fai parte di più spazi di lavoro, scegline prima uno in **Quale spazio di lavoro?**. Poi fai clic su **Autorizza**.
4. In una chat, menziona **@Relaticle** o sceglilo da **+**, poi fai una domanda, ad esempio "cosa c'è nella mia pipeline questo mese?".
::::

## Cosa concede la schermata di consenso

La schermata elenca cosa potrà fare il connettore, e l'elenco segue il tuo ruolo nello spazio di lavoro che scegli: leggere e cercare record, crearli, aggiornarli ed eliminarli e, dove l'email è attiva, leggere, preparare e inviare email. Non può raggiungere i tuoi altri spazi di lavoro, i membri dello spazio di lavoro, la fatturazione o le impostazioni del tuo account.

## Visualizza e revoca le connessioni

::::steps
1. Apri **Token di accesso** dal menu del tuo avatar.
2. Trova l'assistente in **Connettori IA**. Ogni riga mostra lo spazio di lavoro a cui è collegato e i suoi token attivi.
3. Fai clic su **Revoca**, poi su **Conferma**.
::::

![L'elenco dei Connettori IA con Claude e ChatGPT entrambi collegati a Northwind, un token attivo ciascuno e un pulsante di revoca per riga](/help-assets/ai-assistant/connect-claude-or-chatgpt-1.png)

La revoca toglie subito l'accesso all'assistente. Le email che ha messo in coda e che non sono ancora partite passano nella posta in uscita sotto **Non riuscite**, dove puoi inviarle tu con **Riprova**. Puoi ricollegarti in qualsiasi momento.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Spazi di lavoro | Uno per connettore. Per cambiarlo, revocalo e collegati di nuovo |
| Spazi di lavoro in pausa | Non si possono scegliere nella schermata di consenso finché lo spazio di lavoro non ha di nuovo un abbonamento |
| Verifica prima della scrittura | Nessuna in Relaticle. Le modifiche si applicano subito, quindi affidati alle richieste di conferma del tuo assistente |
| Crediti IA | Il tuo assistente non ne consuma. Un [testo IA in una sequenza](/it/help/sequences/create-a-sequence#fai-scrivere-allia-una-parte-dellemail) ne usa 1, anche quando è stato il tuo assistente a iscrivere la persona |
| Restare connessi | L'accesso si rinnova in background. Rivedi la schermata di consenso solo dopo aver revocato e ricollegato, o dopo {{ fact:mcp.refresh_token_days }} giorni senza utilizzo |
| Altri strumenti IA | Qualsiasi client del server MCP può usare lo stesso URL, con un token di accesso personale se non supporta questo flusso di accesso. Vedi [Aggiungi Relaticle a Claude Code](/it/developers/mcp/claude-code), [Aggiungi Relaticle a Cursor](/it/developers/mcp/cursor), [Aggiungi Relaticle a VS Code](/it/developers/mcp/vs-code) e [Aggiungi Relaticle a qualsiasi client MCP con un token](/it/developers/mcp/any-mcp-client). La [guida al server MCP](/it/developers/mcp) copre le installazioni self-hosted |
