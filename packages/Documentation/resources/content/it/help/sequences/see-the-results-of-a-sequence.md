---
title: Vedi i risultati di una sequenza
description: Leggi il tasso di risposta e il tasso di contatto, confronta passaggi e colleghi, scegli un periodo ed esporta le persone che stanno dietro ai numeri.
order: 6
updated: "2026-12-25"
related: [help/sequences/work-through-the-steps, help/sequences/share-a-sequence, help/records/export-your-data]
source: ba0f8b96d1e5
---

Apri la sequenza, fai clic su **Destinatari**, poi su **Riepilogo**. Vedi quante persone hanno risposto, quante hanno raggiunto ogni passaggio e perché le esecuzioni sono terminate.

:::who
{{ fact:roles.can.records.view }}
:::

![Il riepilogo di una sequenza con il tasso di risposta, il tasso di contatto, le persone a ogni passaggio e un grafico delle persone che hanno iniziato ogni settimana](/help-assets/sequences/see-the-results-of-a-sequence-1.png)

## Leggi i due tassi

| Tasso | Che cosa conta |
|---|---|
| **Tasso di risposta** | Le persone che hanno risposto, tra quelle che hanno ricevuto un'email |
| **Tasso di contatto** | Le persone che hai raggiunto, tra quelle che hanno iniziato. Contano una risposta, una riunione fissata e **Contatto avvenuto** |

Per esempio, iniziano 40 persone e 30 di loro hanno già ricevuto un'email. Rispondono in 6, e ne raggiungi altre 4 al telefono. Il tasso di risposta è del 20%, 6 su 30. Il tasso di contatto è del 25%, 10 su 40.

Ogni persona conta una sola volta in un tasso, anche se ha seguito la sequenza due volte.

## Confronta passaggi e colleghi

La tabella dei passaggi mostra quante persone hanno raggiunto ogni passaggio e quante di quelle che ne hanno ricevuto l'email hanno risposto.

Quando più di un membro ha persone nella sequenza, una seconda tabella mostra i tassi di ogni responsabile.

**Registrato** conta ciò che è successo, come email inviate, risposte e rinunce. **Terminato perché** mostra perché le esecuzioni sono terminate. Fai clic su un numero per elencare le persone dietro quel numero. Il grafico mostra le persone in base alla settimana in cui hanno iniziato.

## Scegli un periodo

Fai clic su **Inizio in qualsiasi data** e scegli gli ultimi 30, 90 o 365 giorni, oppure inserisci **Dal** e **Al**. Le date si riferiscono al giorno in cui la persona è stata iscritta, non a quello in cui ha risposto.

## Esporta l'elenco

Fai clic su **Esporta** per avere in un file le persone dell'elenco. Valgono i filtri e la ricerca. Ogni riga contiene il record, la persona, l'indirizzo email, il responsabile, lo stato, il motivo per cui l'esecuzione è terminata, il numero di email inviate e le date.

Il file arriva in **Notifiche**, come ogni altra [esportazione](/it/help/records/export-your-data). {{ fact:roles.can.data.export }}

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Nessuna casella collegata | Relaticle non può trovare le risposte, quindi non c'è un tasso di risposta |
| Risposte tardive | Contano fino a {{ fact:sequences.listen_days }} giorni dopo l'ultimo passaggio. Una riunione dopo la fine non conta |
| Aperture e clic | Non vengono tracciati |
| Record eliminati | Esclusi da ogni numero. Una riga sotto le tabelle dice quanti sono |
