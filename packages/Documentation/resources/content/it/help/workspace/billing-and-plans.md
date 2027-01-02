---
title: Fatturazione e piani
description: Relaticle Cloud addebita un prezzo per spazio di lavoro, qualunque sia il numero di membri. Il proprietario si abbona da Fatturazione, durante o dopo la prova.
order: 3
updated: "2026-12-25"
feature: Billing
related: [help/ai-assistant/ai-credits-and-limits, help/workspace/rename-or-delete-your-workspace]
source: eaf4f468bce3
---

Relaticle Cloud addebita a ogni spazio di lavoro un solo prezzo del piano, qualunque sia il numero di membri. Il tuo primo spazio di lavoro parte con una prova di Cloud Pro di {{ fact:trial.days }} giorni che non richiede la carta.

:::who
{{ fact:roles.can.billing.manage }}
:::

::::steps
1. Fai clic sul nome del tuo spazio di lavoro in cima alla barra laterale, poi su **Fatturazione**.
2. In **Scegli il tuo piano**, seleziona **Annuale** o **Mensile**.
3. Fai clic su **Abbonati ora** in Cloud Pro o Cloud Scale, poi completa il pagamento nella pagina di checkout di Stripe.
::::

Gli altri membri non vedono **Fatturazione** nel menu né in **Impostazioni dello spazio di lavoro**. Un link alla pagina, come quello che compare quando i crediti IA finiscono, mostra loro il piano e i crediti e indica il proprietario che gestisce la fatturazione.

## Quanto costa ogni piano

{{ fact:plans.table }}

Ogni piano ha membri e record illimitati. Enterprise si concorda con noi: fai clic su **Contattaci** nella pagina Fatturazione.

## La prova

La prova usa Cloud Pro con {{ fact:trial.credits }} crediti IA e fino a {{ fact:trial.mailboxes }} casella di posta collegata. I crediti della prova non si ricaricano. Le [sequenze](/it/help/sequences), i modelli IA premium, i crediti mensili del piano e i pacchetti di crediti si sbloccano con il primo pagamento dell'abbonamento. Se ti abboni durante la prova, la carta viene addebitata solo quando la prova finisce. Fino ad allora valgono i limiti della prova.

Ogni proprietario ha una sola prova e un budget di {{ fact:trial.credits }} crediti IA, condiviso da tutti i suoi spazi di lavoro. Il budget copre una prova e qualsiasi abbonamento non ancora addebitato. Uno spazio di lavoro che crei dopo averla usata avvia una prova propria solo mentre paghi per un altro spazio di lavoro. Altrimenti si apre sulla scelta del piano, perché Relaticle Cloud non ha un piano gratuito.

Quando una prova finisce senza abbonamento, lo spazio di lavoro viene sospeso. Il proprietario può fare clic una volta su **Richiedi un'estensione della prova**, nella pagina dello spazio sospeso, per avere altri {{ fact:trial.extension_days }} giorni. I crediti IA non si ricaricano durante l'estensione.

Conserviamo uno spazio di lavoro di prova sospeso per {{ fact:trial.keep_days }} giorni dopo l'ultimo accesso. Se in quel periodo nessuno accede o sceglie un piano, lo eliminiamo insieme ai suoi record. Prima scriviamo due volte al proprietario via email. I giorni si contano dalla fine della prova se da allora nessuno ha effettuato l'accesso, e uno spazio di lavoro che ha acquistato crediti IA non viene mai eliminato in questo modo.

## Cambia o annulla il piano

**Gestisci abbonamento** nella pagina Fatturazione apre il portale di fatturazione. Lì aggiorni il metodo di pagamento, scarichi le fatture, cambi piano o annulli. Un piano annullato resta attivo fino alla fine del periodo pagato, e fino ad allora la pagina Fatturazione offre **Mantieni** seguito dal nome del piano.

Su un piano fatturato da Relaticle, come Enterprise, i cambi di piano passano da noi. In **Gestisci abbonamento** paghi le sue fatture.

## Quando un abbonamento scade

Lo spazio di lavoro viene sospeso: l'app, la REST API, il server MCP e Rela, l'assistente IA integrato, si fermano, e si sospende anche la sincronizzazione di email e calendario. I tuoi record restano salvati. Il proprietario riapre lo spazio di lavoro con tutti i record facendo clic su **Scegli un piano** nella pagina dello spazio sospeso e abbonandosi.

## Crediti IA

I crediti del piano si ricaricano ogni mese nel giorno in cui è iniziato l'abbonamento, anche sui piani annuali. **Acquista altri crediti** nella pagina Fatturazione aggiunge un pacchetto di crediti una tantum. I crediti acquistati si usano dopo quelli mensili e restano a ogni ricarica. Quanto costa un messaggio o un testo IA in una sequenza è spiegato in [Controlla i tuoi crediti IA e i limiti](/it/help/ai-assistant/ai-credits-and-limits).

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Chi paga | Solo il proprietario dello spazio di lavoro si abbona, estende una prova, acquista crediti o apre il portale di fatturazione |
| Prova | {{ fact:trial.days }} giorni, una per proprietario, oppure su uno spazio di lavoro successivo mentre paghi per un altro, più un'estensione di {{ fact:trial.extension_days }} giorni dopo la fine |
| Piano gratuito | Nessuno. Le installazioni self-hosted sono invece gratuite, come spiega [Self-hosting](/it/developers/self-hosting) |
| Spazio di lavoro di prova sospeso | Eliminato dopo {{ fact:trial.keep_days }} giorni senza accessi, a meno che abbia acquistato crediti IA |
| Eliminare uno spazio di lavoro | Annulla il suo abbonamento alla fine del periodo pagato. Annullare l'eliminazione non lo riattiva: scegli **Mantieni** finché il periodo pagato è in corso, oppure abbonati di nuovo dopo |
| Piano fatturato da Relaticle | Lo spazio di lavoro non si può eliminare finché non chiudiamo il piano |
