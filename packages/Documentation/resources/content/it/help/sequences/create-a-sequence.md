---
title: Crea una sequenza
description: Aggiungi i passaggi, scrivi le email, imposta le attese e pubblica. Parti da zero o da una sequenza pronta, poi copiala o archiviala quando vuoi.
order: 1
updated: "2026-12-25"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/sequences/share-a-sequence]
source: f05a77bf9cdd
---

Fai clic su **Sequenze** nella barra laterale, poi su **Nuova sequenza**, aggiungi i passaggi e pubblicali. Non inizia nulla finché non [iscrivi un record](/it/help/sequences/enroll-people-in-a-sequence).

:::who
{{ fact:roles.can.records.create }}
:::

Per esempio, una sequenza ti ricorda di inviare un riepilogo il giorno di una demo, di chiamare due giorni dopo e poi di chiudere il discorso. Se la persona risponde, si ferma lì.

## Creala e pubblicala

::::steps
1. Fai clic su **Sequenze** nella barra laterale, poi su **Nuova sequenza**. Inserisci un **Nome**, per esempio "Follow-up dopo una demo".
2. Fai clic su **Aggiungi passaggio alla sequenza** e scegli un passaggio.
3. Dai un titolo al passaggio. Un passaggio email ha anche **Oggetto** e **Messaggio**.
4. Imposta l'attesa prima di ogni passaggio in giorni di calendario o giorni lavorativi. La riga sopra il passaggio 1 dice quando inizia, per esempio **subito**.
5. Fai clic su **Pubblica** in alto nella pagina.
6. Fai clic su **Attiva**. La sequenza ora accetta nuove iscrizioni e il pulsante diventa **Iscrivi**.
::::

![Una sequenza nell'editor. Il passaggio 1 inizia subito ed è un promemoria email con oggetto e messaggio, seguito da un'attesa e da un'attività per chiamare la persona](/help-assets/sequences/create-a-sequence-1.png)

Finché non hai ancora una sequenza, la pagina ne propone anche tre già pronte: **Dopo una demo**, **Sollecito del preventivo** e **Cliente silenzioso**. Fai clic su una per aprirla come bozza, poi cambia quello che vuoi.

**Anteprima** mostra i passaggi senza i controlli di modifica.

## Scrivi un'email

I pulsanti sotto il messaggio formattano il testo e aggiungono link, elenchi, un'**Immagine** o un **File**.

Fai clic su **Inserisci variabile**, oppure digita due parentesi graffe aperte, per aggiungere un valore come il nome della persona. Relaticle lo compila per ogni persona. Poi fai clic sulla variabile nel testo e scrivi una parola in **Se vuoto, usa**, come "a Lei" quando manca il nome. Senza quella parola, un valore vuoto blocca il passaggio.

Se il tuo spazio di lavoro ha dei modelli di email, **Inserisci un modello** ne copia uno nel passaggio. Se cambi il modello in seguito, il passaggio non cambia.

Le email successive mostrano **Stessa conversazione** al posto di un oggetto, perché rispondono alla prima. Puoi cambiarlo in [Che cosa contiene ogni email](/it/help/sequences/let-steps-run-without-a-person#che-cosa-contiene-ogni-email).

## Fai scrivere all'IA una parte dell'email

L'IA può scrivere una frase o un paragrafo diverso per ogni persona, per esempio una riga su che cosa fa la sua azienda.

::::steps
1. Fai clic nel punto del messaggio in cui va il testo, poi su **IA** sotto il messaggio.
2. In **Che cosa deve scrivere l’IA?**, inserisci un'istruzione, per esempio "Una frase su che cosa fa la sua azienda".
3. Scegli **Una frase** o **Un paragrafo** e fai clic su **Inserisci**. L'istruzione ora si trova nel messaggio.
::::

Per cambiare l'istruzione, fai clic su di essa nel messaggio, modificala e fai clic su **Aggiorna**.

Relaticle scrive il testo una sola volta per ogni persona, entro pochi minuti dalla scadenza del passaggio. Fino ad allora, **Anteprima** e la finestra di iscrizione mostrano l'istruzione.

L'IA legge i nomi e i campi della persona, della sua azienda e dell'opportunità iscritta. Tralascia i campi email, telefono e testo formattato, e i collegamenti ad altri record. Non legge note né email. Se il record non dice abbastanza, il passaggio resta [bloccato](/it/help/sequences/work-through-the-steps#quando-unesecuzione-ha-bisogno-di-te).

L'IA può sbagliare un dato, quindi una persona legge ogni testo prima che l'email parta. Puoi usarlo in un **Promemoria email** o in una **Bozza da verificare**. Un passaggio impostato su **Invia automaticamente** non si può pubblicare con un testo IA.

Su Relaticle Cloud, ogni testo usa [1 credito IA](/it/help/ai-assistant/ai-credits-and-limits#quanto-costa-un-testo-ia-in-una-sequenza) per ogni persona.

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

Un passaggio email può fare di più che ricordartelo. In **Alla scadenza**, scegli **Bozza da verificare** o **Invia automaticamente**. Entrambe le opzioni, insieme ai passaggi **Nota** e **Modifica del record**, aspettano che un proprietario o un amministratore li attivi. Vedi [Passaggi che vanno avanti senza una persona](/it/help/sequences/let-steps-run-without-a-person).

Un'attività va al **Responsabile dell’iscrizione**, a meno che il passaggio non indichi un altro membro. **In caso di ritardo** decide che cosa succede quando nessuno risponde in tempo a un passaggio:

- **Chiudilo al passaggio successivo** è l'opzione predefinita. Il passaggio si chiude quando arriva il momento del successivo. L'ultimo passaggio si chiude {{ fact:sequences.listen_days }} giorni dopo la sua data. Prima di una **Nota**, di una **Modifica del record** o di un'email impostata su **Invia automaticamente**, la scelta diventa **Attendi che sia fatto**, e il passaggio resta aperto finché non rispondi.
- **Chiedimi** lo tiene aperto finché non rispondi o non lo salti.
- **Obbligatorio** lo tiene aperto e non si può saltare.

## Modifica una sequenza con Rela

Apri una sequenza, fai clic su **Chiedi a Rela** e di' che cosa cambiare, per esempio "accorcia la prima email" o "aspetta tre giorni lavorativi prima della chiamata". Rela, l'assistente IA integrato, sa quale sequenza è aperta e mostra la modifica su una scheda, con il testo vecchio e quello nuovo.

Fai clic su **Salva** nella scheda. La pagina aperta si aggiorna da sola e segna ogni passaggio cambiato con **Appena modificato**.

Relaticle salva quello che hai scritto prima che il tuo messaggio parta. Se modifichi la sequenza mentre la scheda aspetta, la scheda non è più aggiornata e non si può salvare. Chiedi di nuovo a Rela.

## Trova, copia o ritira una sequenza

In **Sequenze**, usa **Ordina**, **Raggruppa** e i filtri per trovarne una. Fai clic sulla sua stella per tenerla nella barra laterale. Il menu di ogni sequenza contiene il resto:

- **Nome e descrizione** cambia entrambi.
- **Duplica** crea una bozza con gli stessi passaggi e le stesse impostazioni. La copia è disattivata, senza persone iscritte, senza attivazione e senza caselle consentite.
- **Archivia** disattiva la sequenza e la toglie dall'elenco. Se dentro ci sono ancora persone, scegli tu se si fermano o proseguono. Per riaverla, imposta **Stato** su **Archiviata** e fai clic su **Ripristina**. Resta disattivata finché non fai clic su **Attiva**.
- **Elimina** compare solo per una sequenza mai pubblicata. Questa azione non si può annullare.

Per fermare le nuove persone senza archiviare, fai clic sullo stato accanto ad **Anteprima** e disattiva **Nuove iscrizioni**.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Passaggi | Fino a {{ fact:sequences.max_steps }} in una sequenza |
| Attesa | Da 0 a {{ fact:sequences.max_wait_days }} giorni prima di un passaggio |
| Giorni lavorativi | Escludono sabato e domenica. I giorni festivi contano come lavorativi |
| Giorni e orari attivi | All'inizio, dal lunedì al venerdì, dalle 09:00 alle 17:00 nel tuo fuso orario. Cambiali in **Impostazioni**, in **Programma** |
| File | Fino a {{ fact:sequences.max_files }} in un'email, ciascuno fino a {{ fact:email.max_attachment_size }} e tutti insieme fino a {{ fact:email.max_attachments_total }}. Una casella Microsoft [ne consente meno](/it/help/email-and-calendar/connect-your-microsoft-account#limiti-e-cosa-non-è-possibile) |
| Testi IA | Fino a {{ fact:sequences.max_prompts }} in un'email, mai nell'oggetto. Un'installazione self-hosted richiede una [chiave per Claude o GPT, oppure un modello in Ollama](/it/developers/self-hosting#variabili-dambiente) |
| Immagini | JPG, PNG, GIF o WebP |
| Rela | Scrive il testo di un'email e non può aggiungere file o immagini |
| Piano | Su Relaticle Cloud, un piano a pagamento. La [prova](/it/help/workspace/billing-and-plans) non include le sequenze |
| Quando il piano termina | Non inizia nulla di nuovo e non viene inviato nulla. Puoi ancora leggere le tue sequenze e fermare le persone che ci sono dentro |
| Ruoli | I visualizzatori possono leggere una sequenza, ma non modificarla né iscrivere nessuno |
