---
title: Crea una sequenza
description: Aggiungi i passaggi, imposta l'attesa prima di ognuno e pubblica. Puoi anche chiedere a Rela di cambiare la sequenza aperta.
order: 1
updated: "2026-12-24"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/ai-assistant/approve-what-the-assistant-changes]
source: fd6a9e4c7128
---

Fai clic su **Sequenze** nella barra laterale, poi su **Nuova sequenza**, aggiungi i passaggi e pubblicali. Non inizia nulla finché non [iscrivi un record](/it/help/sequences/enroll-people-in-a-sequence).

:::who
{{ fact:roles.can.records.create }}
:::

Per esempio, una sequenza ti ricorda di inviare un riepilogo il giorno di una demo, di chiamare due giorni dopo e poi di chiudere il discorso. Se la persona risponde, si ferma lì.

## Creala e pubblicala

::::steps
1. Fai clic su **Sequenze** nella barra laterale, poi su **Nuova sequenza**. Inserisci un **Nome**, per esempio "Seguito dopo una demo".
2. Fai clic su **Aggiungi passaggio alla sequenza** e scegli un passaggio.
3. Dai un titolo al passaggio. Un passaggio email ha anche **Oggetto** e **Messaggio**.
4. Imposta l'attesa prima di ogni passaggio in giorni di calendario o giorni lavorativi. La riga sopra il passaggio 1 dice quando inizia, per esempio **subito**.
5. Fai clic su **Pubblica** in alto nella pagina.
6. Fai clic su **Attiva**. La sequenza ora accetta nuove iscrizioni.
::::

![Una sequenza nell'editor. Il passaggio 1 inizia subito ed è un promemoria email con oggetto e messaggio, seguito da un'attesa e da un'attività per chiamare la persona](/help-assets/sequences/create-a-sequence-1.png)

Digita due parentesi graffe aperte in un messaggio per inserire una variabile, come il nome della persona. Relaticle la compila per ogni record.

**Anteprima** mostra i passaggi senza i controlli di modifica.

## Modificala in seguito

Relaticle salva da solo ogni modifica nella bozza. Le nuove iscrizioni usano la versione pubblicata finché non fai di nuovo clic su **Pubblica**.

Un passaggio non finito, per esempio uno senza titolo, blocca il salvataggio di tutta la bozza. In alto nella pagina compaiono allora **Non salvato** e il motivo. Completa il passaggio e viene salvato tutto.

Per scartare le modifiche non pubblicate, fai clic sullo stato accanto ad **Anteprima**, poi su **Annulla le modifiche**. La bozza torna alla versione pubblicata. Questa azione non si può annullare.

## I passaggi

| Passaggio | Che cosa succede nel suo giorno |
|---|---|
| **Promemoria email** | Un'attività per inviare l'email che hai scritto. Relaticle non la invia |
| **Attività** | Un'attività per una persona, come una chiamata, un messaggio LinkedIn o un preventivo |
| **Nota** | Relaticle aggiunge una nota al record |
| **Modifica del record** | Relaticle imposta o svuota campi del record |

Un passaggio email può fare più che ricordartelo. In **Alla scadenza**, scegli **Bozza da verificare** o **Invia automaticamente**. Entrambe le opzioni, insieme ai passaggi **Nota** e **Modifica del record**, aspettano che un proprietario o un amministratore li attivi. Vedi [Passaggi che vanno avanti senza una persona](/it/help/sequences/let-steps-run-without-a-person).

Un'attività va al **Responsabile dell’iscrizione**, a meno che il passaggio non indichi un altro membro. **In caso di ritardo** decide che cosa succede quando nessuno risponde in tempo a un passaggio:

- **Chiudilo al passaggio successivo** è l'opzione predefinita. Il passaggio si chiude quando arriva il momento del successivo. Aspetta se il passaggio successivo va avanti senza una persona. L'ultimo passaggio si chiude 14 giorni dopo la sua data.
- **Chiedimi** lo tiene aperto finché non rispondi o lo salti.
- **Obbligatorio** lo tiene aperto e non si può saltare.

## Modifica una sequenza con Rela

Apri una sequenza, fai clic su **Chiedi a Rela** e di' che cosa cambiare, per esempio "accorcia la prima email" o "aspetta tre giorni lavorativi prima della chiamata". Rela, l'assistente IA integrato, sa quale sequenza è aperta e mostra la modifica su una scheda, con il testo vecchio e quello nuovo.

Fai clic su **Salva** nella scheda. La pagina aperta si aggiorna da sola e segna ogni passaggio cambiato con **Appena modificato**.

Relaticle salva quello che hai scritto prima di inviare il messaggio. Se modifichi la sequenza mentre la scheda aspetta, la scheda non è più aggiornata e non si può salvare. Chiedi di nuovo a Rela.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Passaggi | Fino a {{ fact:sequences.max_steps }} in una sequenza |
| Attesa | Da 0 a {{ fact:sequences.max_wait_days }} giorni prima di un passaggio |
| Giorni lavorativi | Escludono sabato e domenica. I giorni festivi contano come lavorativi |
| Giorni e orari attivi | All'inizio, dal lunedì al venerdì, dalle 09:00 alle 17:00 nel tuo fuso orario. Cambiali in **Impostazioni**, in **Programma** |
| Eliminazione | Una sequenza si può rinominare, ma non eliminare. Disattiva **Nuove iscrizioni** per ritirarla |
| Piano | Su Relaticle Cloud, un piano a pagamento. La [prova](/it/help/workspace/billing-and-plans) non include le sequenze |
| Ruoli | I visualizzatori possono leggere una sequenza, ma non modificarla né iscrivere qualcuno |
