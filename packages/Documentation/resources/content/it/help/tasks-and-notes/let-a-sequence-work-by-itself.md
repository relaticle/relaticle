---
title: Lascia che una sequenza lavori da sola
description: Una sequenza può aggiungere note, cambiare campi, inviare email o avviarsi da sola. Un proprietario o un amministratore lo consente prima.
order: 5
updated: "2026-12-24"
related: [help/tasks-and-notes/follow-up-with-a-sequence, help/email-and-calendar/connect-your-google-account, help/workspace/manage-members-and-roles]
source: aed15cca7c55
---

Una sequenza crea attività per le persone finché un proprietario o un amministratore non consente di più. Apri le sue **Impostazioni** e fai clic sul pulsante per attivare la versione in **Lavoro senza una persona**, e potrà anche aggiungere note, cambiare campi e inviare email.

:::who
{{ fact:roles.can.members.manage }} I membri possono preparare i passaggi e il trigger, e ogni persona consente la propria casella.
:::

## Che cosa richiede l'attivazione

| Passaggio | Che cosa fa una volta attivo |
|---|---|
| **Nota** | Aggiunge una nota al record iscritto |
| **Modifica del record** | Imposta o svuota campi di un'azienda, una persona o un'opportunità |
| **Bozza di email** | Prepara l'email, poi aspetta che il mittente approvi quel messaggio esatto |
| **Email automatica** | Invia l'email senza altri clic |

I passaggi **Nota** e **Modifica del record** si aggiungono nell'editor. L'editor aggiunge le email come promemoria. Per cambiarne una, apri la sequenza, fai clic su **Chiedi a Rela** e di' "invia il passaggio 2 automaticamente" o "prepara il passaggio 2 come bozza che approvo io". Rela è l'assistente IA integrato e non può attivare nulla.

## Attiva una versione

::::steps
1. Pubblica la sequenza.
2. Apri **Impostazioni** e leggi **Lavoro senza una persona**. Elenca ogni passaggio, quando avviene, il testo e chi può essere iscritto.
3. Come proprietario o amministratore, fai clic su **Attiva la versione** con il suo numero.
4. Se la sequenza invia email, ogni responsabile di iscrizioni fa clic su **Consenti la mia casella** nella stessa pagina.
::::

Fino ad allora questi passaggi restano bloccati e non viene inviato nulla. Le attività di promemoria proseguono come sempre. Una nuova versione richiede la propria attivazione, perché i suoi passaggi possono essere cambiati.

Per ritirare il permesso, fai clic su **Revoca**: questi passaggi si fermano per tutti i record di quella versione. **Non consentire più** ferma solo le email di una casella.

## Come viene inviata l'email

Un'email parte dalla casella del responsabile dell'iscrizione, nei giorni e orari attivi delle **Impostazioni**. Contiene un link per annullare l'iscrizione. Per un passaggio **Bozza di email**, il mittente apre **Destinatari**, legge il messaggio e fa clic su **Approva e metti in coda**.

Un passaggio resta bloccato, con il motivo visibile, quando un controllo non riesce. Per esempio, una casella scollegata, un valore mancante o un indirizzo che ha rinunciato. Correggi la causa, poi il responsabile fa clic su **Verifica di nuovo**.

Se il tuo provider di posta non conferma un'email, Relaticle non la invia mai di nuovo da solo. Guarda nella cartella **Inviati**, poi contrassegnala come inviata o inviala di nuovo.

## Indirizzi soppressi

Un indirizzo viene soppresso quando la persona annulla l'iscrizione, quando la sua email viene respinta in modo definitivo o quando scegli **Registra rinuncia** nel menu **Altre azioni** di un'esecuzione. Nessuna sequenza dello spazio di lavoro gli scrive più. Un promemoria diventa comunque un'attività, con un avviso.

In **Sequenze**, fai clic su **Indirizzi soppressi** per vedere l'elenco o aggiungerne uno. Un proprietario o un amministratore può **revocare** la soppressione.

## Inizia da un trigger

Un trigger propone un record quando viene creato, o quando un campo a scelta singola passa a un valore che scegli tu. Per esempio, un'opportunità passa a Proposta e la sequenza "Seguito della proposta" la propone.

::::steps
1. Nell'editor, fai clic su **Aggiungi un trigger** nella prima scheda.
2. Scegli il **Tipo di record** e l'**Evento**. In **Origini**, decidi se contano anche le importazioni e la sincronizzazione della casella.
3. Pubblica la sequenza.
4. Come proprietario o amministratore, riapri la scheda e fai clic su **Attiva**.
::::

Ogni corrispondenza aspetta poi in **Destinatari** finché qualcuno non fa clic su **Accetta e avvia** o **Scarta**. Quando ti fidi del trigger, fai clic su **Avvia da solo**: ogni corrispondenza chiara parte senza revisione, e il responsabile dell'esecuzione sei tu. Una corrispondenza che richiede una decisione aspetta ancora.

## Quando un valore è cambiato nel frattempo

Un passaggio **Modifica del record** non sovrascrive mai un valore che qualcuno ha modificato dopo l'inizio dell'esecuzione. Mostra il valore all'iscrizione, quello attuale e quello che imposterebbe. Il responsabile dell'iscrizione fa clic su **Applica la modifica** o salta il passaggio.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Email | Richiede una casella [Google](/it/help/email-and-calendar/connect-your-google-account) o [Microsoft](/it/help/email-and-calendar/connect-your-microsoft-account) collegata che possa inviare |
| Tipo di email nell'editor | Si vede lì, ma si cambia con Rela, l'API o un assistente IA collegato |
| Chiamate e attività | Le fa sempre una persona |
| Trigger | Solo i record che cambiano dopo l'attivazione del trigger. Quelli che corrispondono già non vengono mai proposti |
| Campi del trigger | Solo campi a scelta singola |
| Filtri del trigger | Si impostano chiedendo a Rela. L'editor può solo rimuoverne uno |
| Modifica del record | Non elimina e non crea mai un record |
| Nuova versione | Parte non attivata e con il trigger disattivato |
| Un proprietario o un amministratore se ne va | Ciò che ha attivato si ferma finché un altro proprietario o amministratore non lo controlla |
