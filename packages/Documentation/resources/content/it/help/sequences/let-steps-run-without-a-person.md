---
title: Passaggi che vanno avanti senza una persona
description: Una sequenza può inviare email, aggiungere note o cambiare campi da sola. Prima un proprietario o amministratore consente ogni versione, e può revocarla.
order: 4
updated: "2026-12-25"
related: [help/sequences/create-a-sequence, help/sequences/enroll-people-in-a-sequence, help/email-and-calendar/connect-your-google-account]
source: 783e2df572ad
---

Pubblica la sequenza, attivala, poi apri le sue **Impostazioni** e fai clic su **Attiva la versione 1** in **Lavoro senza una persona**. Fino ad allora questi passaggi restano bloccati e non viene inviato nulla.

:::who
{{ fact:roles.can.members.manage }} I membri possono preparare i passaggi, e ogni persona consente la propria casella.
:::

## Che cosa richiede l'attivazione

| Passaggio | Che cosa fa una volta attivo |
|---|---|
| **Nota** | Aggiunge una nota al record iscritto |
| **Modifica del record** | Imposta o svuota campi di un'azienda, una persona o un'opportunità |
| Email impostata su **Bozza da verificare** | Prepara l'email, poi aspetta che il mittente approvi quel messaggio esatto |
| Email impostata su **Invia automaticamente** | Invia l'email senza altri clic. Non può contenere un [testo IA](/it/help/sequences/create-a-sequence#fai-scrivere-allia-una-parte-dellemail) |

Lo scegli per ogni passaggio email nell'editor, in **Alla scadenza**. All'inizio ogni passaggio email è impostato su **Avvisa una persona**.

## Attiva una versione

::::steps
1. Fai clic su **Pubblica**, poi su **Attiva**.
2. Apri **Impostazioni** e leggi **Lavoro senza una persona**. Elenca ogni passaggio, quando avviene, il testo e chi può essere iscritto.
3. Come proprietario o amministratore, fai clic su **Attiva la versione 1**. Il numero è quello della versione pubblicata.
4. Se la sequenza invia email, ogni persona di cui usa la casella fa clic su **Consenti la mia casella** in **Caselle di invio**.
::::

Metti in funzione la sequenza con **Attiva** prima di attivare la versione. L'attivazione di una versione copre solo ciò che è stato verificato. Se la sequenza era disattivata, metterla in funzione dopo richiede una seconda attivazione. Lo stesso vale se più tardi qualcuno collega una casella allo spazio di lavoro.

Nel frattempo le attività di promemoria proseguono come sempre. Una nuova versione richiede la propria attivazione, perché i suoi passaggi potrebbero essere cambiati.

Per ritirare l'attivazione, fai clic su **Revoca**: questi passaggi si fermano per tutti i record di quella versione.

## Consenti una casella

Un'email parte dalla casella scelta in **Invia da** quando la persona è stata iscritta. Il titolare di quella casella ne consente l'uso, solo per questa sequenza.

Un collega può chiederti la casella. La domanda aspetta in **Notifiche**, sotto **Richieste**. Se fai clic su **Consenti**, il responsabile delle persone iscritte dalla tua casella sei tu, con le loro risposte, bozze e attività.

Per ritirare il consenso, fai clic su **Non consentire più** in **Impostazioni**. Se non puoi modificare la sequenza, trovi **Non consentire più** nella pagina **Sequenze**. Può fermarlo anche un proprietario o un amministratore.

## Che cosa contiene ogni email

Apri **Impostazioni** e guarda in **Email**. Fai clic su **Pubblica** dopo una modifica.

| Impostazione | Che cosa fa |
|---|---|
| **Un’unica conversazione** | Attiva all'inizio. Ogni email successiva risponde a quella precedente, con "Re:" e il primo oggetto. Disattivala per dare a ogni email il proprio oggetto |
| **Firma** | Attiva all'inizio. Aggiunge la [firma](/it/help/email-and-calendar/read-and-reply-to-email#aggiungi-una-firma) predefinita della casella che invia |
| **Link per annullare l’iscrizione** | Quattro testi tra cui scegliere, come "Annulla l’iscrizione" o "Non è la persona giusta? Annulla l’iscrizione". Il link in sé resta sempre |

La legge degli Stati Uniti chiede un indirizzo postale nelle email commerciali. Per aggiungere il tuo, un proprietario o un amministratore apre **Impostazioni dello spazio di lavoro**, **Generale**, inserisce l'**Indirizzo postale** in **Sequenze** e fa clic su **Salva**. Da quel momento compare sotto il link per annullare l'iscrizione in ogni email che una sequenza invia.

La firma, il link e l'indirizzo sono solo nelle email che invia Relaticle. Quando un passaggio ti ricorda di inviare l'email, aggiungi tu la tua firma.

## Quando partono le email

Le email partono nei giorni e orari attivi delle **Impostazioni**, ad almeno {{ fact:sequences.gap_minutes }} minuti l'una dall'altra per ogni casella. Le email di follow-up hanno la precedenza sulle prime email. Un elenco lungo può quindi richiedere giorni, e la [finestra di iscrizione](/it/help/sequences/enroll-people-in-a-sequence#avvia-un-elenco-lungo) mostra il giorno in cui parte la prima email all'ultima persona.

Una casella invia fino a {{ fact:sequences.daily_limit }} email di sequenze al giorno. Se hai inserito un tuo [limite di invio](/it/help/email-and-calendar/connect-your-google-account#gestisci-un-account-collegato) per la casella, le sequenze ne usano al massimo tre quarti. Così puoi sempre scrivere tu alle persone.

Per un passaggio **Bozza da verificare**, il mittente apre **Destinatari**, legge il messaggio e sceglie uno dei tre pulsanti:

- **Approva e metti in coda** lo invia al prossimo momento libero.
- **Modifica** cambia l'oggetto e il testo solo per questa persona. La sequenza e le altre persone mantengono il loro testo. La firma e il link per annullare l'iscrizione restano, e un'email che risponde a una precedente mantiene il suo oggetto.
- **Salta passaggio** non invia nulla e continua con il passaggio successivo. Un passaggio **Obbligatorio** non si può saltare.

Un passaggio resta bloccato, con il motivo visibile, quando un controllo non riesce. Per esempio, una casella scollegata, un valore mancante o un indirizzo che ha rinunciato. Correggi la causa, poi il responsabile fa clic su **Verifica di nuovo**. L'email non passa mai a un'altra casella.

Se il tuo provider di posta non conferma un'email, Relaticle non la invia mai di nuovo da solo. Guarda nella cartella **Posta inviata**, poi contrassegnala come inviata o inviala di nuovo.

## Lista di esclusione

Nessuna sequenza dello spazio di lavoro scrive a un indirizzo di questa lista. Un promemoria per quell'indirizzo diventa comunque un'attività, con un avviso.

| Perché l'indirizzo è nella lista | Si può rimuovere? |
|---|---|
| La persona ha fatto clic sul link per annullare l'iscrizione | No |
| Hai scelto **Registra rinuncia** nel menu **Altre azioni** di un'esecuzione | Sì, da un proprietario o un amministratore |
| Un'email inviata alla persona è stata respinta in modo definitivo | Sì, da un proprietario o un amministratore |

In **Sequenze**, fai clic su **Lista di esclusione** per vederla, aggiungere un indirizzo o usare **Rimuovi** su uno.

## Quando un valore è cambiato nel frattempo

Un passaggio **Modifica del record** non sovrascrive mai un valore che qualcuno ha modificato dopo l'inizio dell'esecuzione. Mostra il valore all'iscrizione, quello attuale e quello che imposterebbe. Il responsabile dell'iscrizione fa clic su **Applica la modifica** o salta il passaggio.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Email | Richiede una casella [Google](/it/help/email-and-calendar/connect-your-google-account) o [Microsoft](/it/help/email-and-calendar/connect-your-microsoft-account) collegata che possa inviare |
| Un limite di invio di 1 | Non lascia nessuna email per le sequenze. Imposta il limite orario e quello giornaliero della casella su 2 o più |
| Casella Microsoft | Un'email successiva può aspettare fino a un giorno che Outlook colleghi quella precedente. Trascorso quel tempo, parte come nuova email |
| Attività | Le fa sempre una persona |
| Modifica del record | Non elimina e non crea mai un record |
| Rela e gli assistenti IA collegati | Possono preparare questi passaggi, ma non attivarli |
| Un proprietario o un amministratore lascia lo spazio di lavoro | Ciò che ha attivato si ferma finché un altro proprietario o amministratore non lo controlla |
