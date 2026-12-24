---
title: Segui i contatti con una sequenza
description: Una sequenza è un elenco di passaggi con un'attesa prima di ognuno. Iscrivi una persona e ogni passaggio diventa un'attività nel suo giorno.
order: 4
updated: "2026-12-24"
related: [help/tasks-and-notes/let-a-sequence-work-by-itself, help/tasks-and-notes/work-with-tasks, help/ai-assistant/approve-what-the-assistant-changes]
source: e4057970f506
---

Fai clic su **Sequenze** nella barra laterale, poi su **Nuova sequenza**, aggiungi i passaggi, pubblicali e fai clic su **Iscrivi** per avviarla con una persona. Ogni passaggio diventa un'attività nel suo giorno, e tu registri l'esito prima che venga pianificato il successivo.

:::who
{{ fact:roles.can.records.create }}
:::

Per esempio, una sequenza ti dà il giorno di una demo l'attività di inviare un riepilogo, due giorni dopo l'attività di chiamare e poi l'attività di chiudere il discorso. Se la persona risponde, ti fermi lì.

## Creala e pubblicala

::::steps
1. Fai clic su **Sequenze** nella barra laterale, poi su **Nuova sequenza**. Inserisci un **Nome**, per esempio "Seguito dopo una demo".
2. Fai clic su **Aggiungi passaggio alla sequenza** e scegli un passaggio.
3. Dai un titolo al passaggio. Un passaggio email ha anche **Oggetto** e **Messaggio**. Digita due parentesi graffe aperte nel messaggio per inserire una variabile, come il nome della persona.
4. Imposta l'attesa prima di ogni passaggio in giorni di calendario o giorni lavorativi. La riga sopra il passaggio 1 dice quando inizia, per esempio **subito**.
5. Fai clic su **Pubblica versione 1**. Si apre il pannello di stato.
6. Attiva **Nuove iscrizioni**.
::::

![Una sequenza nell'editor. Il passaggio 1 inizia subito ed è un promemoria email con oggetto e messaggio, seguito da un'attesa e da un promemoria chiamata](/help-assets/tasks-and-notes/follow-up-with-a-sequence-1.png)

**Anteprima** mostra i passaggi senza i controlli di modifica. Le modifiche successive restano nella bozza finché non pubblichi di nuovo.

## I passaggi

| Passaggio | Che cosa succede nel suo giorno |
|---|---|
| **Promemoria email** | Un'attività per inviare l'email che hai scritto. Relaticle non la invia |
| **Promemoria chiamata** | Un'attività per fare una chiamata |
| **Attività interna** | Un'attività per altro, come preparare un preventivo |
| **Nota** | Relaticle aggiunge una nota al record, senza una persona |
| **Modifica del record** | Relaticle imposta o svuota campi del record, senza una persona |

I passaggi **Nota** e **Modifica del record** aspettano che un proprietario o un amministratore li attivi. Vedi [Lascia che una sequenza lavori da sola](/it/help/tasks-and-notes/let-a-sequence-work-by-itself).

Un'attività va al **Responsabile dell’iscrizione**, a meno che il passaggio non indichi un altro membro. **In caso di ritardo** decide che cosa succede quando nessuno risponde in tempo a un passaggio:

- **Chiedimi** lo tiene aperto finché non rispondi o lo salti.
- **Obbligatorio** lo tiene aperto e non si può saltare.
- **Scade al passaggio successivo** lo chiude quando arriva il momento del passaggio successivo. L'ultimo passaggio non può usarlo.

## Iscrivi le persone

Puoi partire da quattro punti:

- Nella sequenza, fai clic su **Iscrivi** e cerca i record.
- In un elenco come **Persone**, seleziona le righe e fai clic su **Iscrivi alla sequenza**.
- Nella pagina di un record, fai clic sull'icona **Iscrivi alla sequenza**.
- Chiedi a Rela, l'assistente IA integrato.

La finestra mostra il piano di ogni record con le date reali prima che inizi qualcosa. Lì puoi cambiare il testo o un'attesa per un singolo record. A un record segnato **Da verificare** manca qualcosa, come una persona o un indirizzo email. Fai clic su **Iscrivi** quando il piano va bene.

Se la persona ha già passaggi aperti in un'altra sequenza, la nuova esecuzione aspetta che il suo responsabile faccia clic su **Avvia comunque**.

## Lavora sui passaggi

Apri la sequenza e fai clic su **Destinatari**. Scegli una persona per vedere il passaggio attuale, quelli che mancano e ciò che è già successo.

- Per un'email, inviala dalla tua casella e fai clic su **Registra email inviata**.
- Per una chiamata, fai clic su **Nessuna risposta** per andare al passaggio successivo, o su **Ha risposto** per terminare l'esecuzione.
- Per un'attività, fai clic su **Completa attività**.

Indica quando l'hai fatto in **Ora effettiva del tentativo** e fai clic su **Conferma**. L'attesa successiva parte da quel momento. Puoi anche segnare l'attività come completata in **Attività**. Questo completa un passaggio **Attività interna**, ma per un'email o una chiamata la sequenza chiede ancora l'esito.

![La scheda Destinatari di una sequenza. Il passaggio attuale di una persona è un promemoria chiamata, con i pulsanti Ha risposto e Nessuna risposta, sopra l'elenco dei passaggi](/help-assets/tasks-and-notes/follow-up-with-a-sequence-2.png)

**Metti in pausa**, **Riprendi**, **Interrompi**, **Riassegna** e **Salta passaggio** agiscono sull'esecuzione di una sola persona. Per mettere in pausa o interrompere serve un motivo.

## Quando una sequenza termina da sola

Un'esecuzione termina dopo l'ultimo passaggio, o prima quando non c'è più nulla da seguire. Apri **Impostazioni** e guarda in **Uscite**.

- **Il destinatario risponde** è sempre attivo. Funziona per un'email collegata all'esecuzione: apri quindi l'esecuzione e usa **Collega un’email inviata** dopo averla inviata.
- **Riunione fissata** termina l'esecuzione quando una nuova riunione con la persona è confermata nel calendario del responsabile.
- **Fase dell’opportunità** la termina quando l'opportunità raggiunge una fase che scegli tu.

Risposte e riunioni richiedono una [casella collegata](/it/help/email-and-calendar/connect-your-google-account). Se Relaticle non è sicuro che una risposta appartenga all'esecuzione, la mette in pausa e chiede al responsabile.

## Modifica una sequenza con Rela

Apri una sequenza, fai clic su **Chiedi a Rela** e di' che cosa cambiare, per esempio "accorcia la prima email" o "aspetta tre giorni lavorativi prima della chiamata". Rela sa quale sequenza è aperta e mostra la modifica su una scheda, con il testo vecchio e quello nuovo.

Fai clic su **Salva** nella scheda. La pagina aperta si aggiorna da sola e segna ogni passaggio cambiato con **Appena modificato**. Il testo non salvato entra nella bozza quando invii il messaggio. Se scrivi mentre la scheda aspetta, scegli tra **Annulla le mie modifiche** e **Salva la mia bozza al suo posto**.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Passaggi | Fino a {{ fact:sequences.max_steps }} in una sequenza |
| Attesa | Da 0 a {{ fact:sequences.max_wait_days }} giorni prima di un passaggio |
| Record alla volta | Fino a {{ fact:sequences.max_records }} |
| Giorni lavorativi | Escludono sabato e domenica. I giorni festivi contano come lavorativi |
| Giorni e orari attivi | All'inizio, dal lunedì al venerdì, dalle 09:00 alle 17:00 nel tuo fuso orario. Cambiali in **Impostazioni**, in **Programma** |
| Iscrizioni in corso | Mantengono la versione con cui sono iniziate. Pubblicare cambia solo le nuove |
| **Nuove iscrizioni** disattivate | Impedisce a nuovi record di iniziare. Quelle in corso proseguono |
| Eliminazione | Una sequenza si può rinominare, ma non eliminare. Disattiva **Nuove iscrizioni** per ritirarla |
| Ruoli | I visualizzatori possono leggere una sequenza, ma non modificarla né iscrivere qualcuno |
