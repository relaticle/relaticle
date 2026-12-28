---
title: Chiedi a Rela dei dati del tuo CRM
description: Chiedi a Rela con parole semplici delle tue aziende, persone, opportunità, attività e note, e ricevi risposte con il link a ogni record citato.
order: 1
updated: "2026-12-04"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/getting-started/find-anything-with-search-and-filters]
source: 55d70edaf943
---

Rela, l'assistente IA integrato, risponde a domande in linguaggio semplice sulle tue aziende, persone, opportunità, attività e note, e collega ogni record che nomina. Scrivi in **Chiedi qualsiasi cosa...** nella pagina Home oppure fai clic su **Chiedi a Rela** nella barra in alto, con un massimo di 5.000 caratteri e un file fino a {{ fact:chat.max_attachment_size }} per messaggio.

::::steps
1. Apri **Home** e scrivi in **Chiedi qualsiasi cosa...**, oppure fai clic su **Chiedi a Rela** nella barra in alto per aprire la chat sopra la pagina in cui ti trovi.
2. Fai la tua domanda con parole semplici, per esempio quali opportunità si chiudono questo mese.
3. Per condividere un file, fai clic su **Allega un file CSV, TXT o MD**.
4. Invia il messaggio. Rela risponde nella chat e collega ogni record che menziona.
::::

![La casella del messaggio nella Home con una domanda sulle opportunità che si chiudono questo mese, pronta per l'invio, sopra il pulsante per allegare, il selettore del modello su Auto e il pulsante di invio](/help-assets/ai-assistant/ask-questions-about-your-data-1.png)

Digita **@** per menzionare un record. Aziende, persone, opportunità, attività e note compaiono mentre scrivi, e Rela legge quello che scegli.

## A cosa può rispondere Rela

- **Trovare record.** Cerca come puoi farlo tu e collega ogni record che menziona.
- **Riepiloghi.** Una sintesi di un'azienda e di tutto ciò che vi è associato, o una panoramica dello spazio di lavoro.
- **Numeri della pipeline.** Conteggi e totali per fase o per azienda, direttamente dalle tue opportunità.
- **Membri.** Chi fa parte dello spazio di lavoro, così puoi assegnare il lavoro.
- **File.** Le righe di un CSV diventano record proposti, {{ fact:chat.attachment_rows }} per risposta. Per il resto di un file di persone o aziende, Rela ti rimanda alla procedura guidata di importazione.

Quando apri la chat dalla pagina di un record, un chip sopra la casella del messaggio indica quel record e Rela lo usa come contesto. Chiudi il chip per escludere il record.

## Gestisci le tue conversazioni

Ogni chat viene salvata e riceve un titolo dal primo scambio. Nel gruppo **Chat** della barra laterale, il menu di una riga offre **Rinomina chat** ed **Elimina chat**, e **Tutte le chat** apre un elenco in cui puoi cercare. Fai clic su **Nuova chat** o premi `n` per iniziarne un'altra.

Sotto ogni risposta puoi copiarla, rigenerarla o valutarla con un pollice in su o in giù. Passa il mouse su un messaggio che hai inviato e fai clic su **Modifica messaggio** per cambiarlo: la conversazione riprende da lì.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Lunghezza del messaggio | 5.000 caratteri |
| File | Un file CSV, TXT o MD per messaggio, fino a {{ fact:chat.max_attachment_size }} |
| Testo in un file TXT o MD | Rela legge i primi {{ fact:chat.text_file_limit }} di ogni file. Una chat contiene fino a {{ fact:chat.conversation_text_limit }} di testo allegato, poi inizi una nuova chat per allegarne altro |
| Righe proposte da un CSV | {{ fact:chat.attachment_rows }} per risposta, con un link alla procedura guidata di importazione per il resto di un file di persone o aziende |
| Tempo di risposta | Una risposta si interrompe dopo {{ fact:chat.reply_timeout }} secondi e lo segnala. Chiedi una risposta più breve o divisa in parti. Le modifiche già proposte restano sulla loro scheda |
| Velocità di invio | Lo spazio di lavoro condivide un limite al minuto. Oltre il limite, la chat mostra **Invii troppo rapidi** con un conto alla rovescia e invia il tuo messaggio da sola |
| Modifiche | Ogni creazione, aggiornamento o eliminazione attende la tua approvazione, come spiega [Approva le modifiche proposte da Rela](/it/help/ai-assistant/approve-what-the-assistant-changes) |
| Esportazioni | Rela non può esportare record in un file. Ti rimanda alla pagina che può farlo |
