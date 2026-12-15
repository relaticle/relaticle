---
title: Controlla i crediti IA e i limiti
description: Ogni messaggio a Rela costa almeno 1 credito dalla quota mensile del tuo spazio di lavoro su Relaticle Cloud. Scopri cosa include ogni piano e come ricaricare.
order: 4
updated: "2026-12-04"
feature: Billing
related: [help/ai-assistant/choose-an-ai-model, help/workspace/billing-and-plans]
source: bfb0df27f65c
---

Su Relaticle Cloud, ogni messaggio a Rela, l'assistente IA integrato, costa almeno 1 credito della quota mensile, e di più con un modello costoso o quando Rela usa degli strumenti. Il saldo è in **Fatturazione**, **Crediti IA**, nelle impostazioni dello spazio di lavoro, e la quota si rinnova ogni mese nel giorno di inizio dell'abbonamento.

:::who
Ogni membro può vedere il saldo. Solo il proprietario dello spazio di lavoro può acquistare crediti.
:::

::::steps
1. Fai clic sul nome dello spazio di lavoro nella barra laterale per aprirne le impostazioni, poi apri **Fatturazione**.
2. Leggi **Crediti IA**: i crediti disponibili, quanti ne hai usati della quota mensile e la data di rinnovo.
3. Per ricaricare, fai clic su **Acquista altri crediti**.
::::

## Cosa include ogni piano

{{ fact:credits.table }}

I crediti appartengono all'intero spazio di lavoro, non a ogni singola persona. Gli spazi di lavoro a pagamento possono acquistare pacchetti di crediti. I crediti acquistati si usano solo dopo la quota mensile e non scadono mai. Quanto costa ogni piano è spiegato in [Fatturazione e piani](/it/help/workspace/billing-and-plans).

## Quanto costa un messaggio

Una risposta costa il moltiplicatore di crediti del modello più mezzo credito per ogni strumento che Rela usa, come la ricerca di record o la stesura di una proposta, arrotondato per eccesso. I moltiplicatori sono in [Scegli il modello IA usato da Rela](/it/help/ai-assistant/choose-an-ai-model). Ogni ricerca web aggiunge {{ fact:chat.web_search_credits }} crediti, come spiega [Fai ricerche su un'azienda con Rela](/it/help/ai-assistant/research-a-company-with-rela). Il costo finale si definisce quando la risposta è completa.

## Quando i crediti finiscono

La chat mostra **Hai usato tutti i tuoi crediti IA** con la data di rinnovo, e i nuovi messaggi attendono fino ad allora. Negli spazi di lavoro a pagamento lo stesso avviso ha un pulsante **Aggiungi crediti**. Solo i messaggi a Rela consumano crediti: il resto del CRM continua a funzionare.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Risposta più economica | 1 credito |
| Rinnovo | Ogni mese nel giorno in cui è iniziato l'abbonamento, anche con i piani annuali. La quota di una prova dura per tutta la prova |
| Messaggi al minuto | Condivisi dallo spazio di lavoro, in base al piano, come mostra la tabella sopra. Oltre il limite, la chat mostra **Invii troppo rapidi** e invia il tuo messaggio da sola |
| Assistenti collegati | Claude, ChatGPT e gli altri client del server MCP non consumano mai crediti |
| Installazioni self-hosted | Nessun limite di crediti. Rela funziona con la chiave del tuo fornitore o con un modello locale, e vale solo un limite al minuto, impostato come descrive la [Guida al self-hosting](/it/developers/self-hosting) |
