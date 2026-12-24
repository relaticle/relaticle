---
title: Passaggi che vanno avanti senza una persona
description: Una sequenza può inviare email, aggiungere note o cambiare campi da sola. Un proprietario o un amministratore consente ogni versione e può revocarla.
order: 4
updated: "2026-12-24"
related: [help/sequences/work-through-the-steps, help/email-and-calendar/connect-your-google-account, help/workspace/manage-members-and-roles]
source: 58caed9b6e94
---

Pubblica la sequenza, apri le sue **Impostazioni** e fai clic su **Attiva la versione 1** in **Lavoro senza una persona**. Fino ad allora questi passaggi restano bloccati e non viene inviato nulla.

:::who
{{ fact:roles.can.members.manage }} I membri possono preparare i passaggi, e ogni persona consente la propria casella.
:::

## Che cosa richiede l'attivazione

| Passaggio | Che cosa fa una volta attivo |
|---|---|
| **Nota** | Aggiunge una nota al record iscritto |
| **Modifica del record** | Imposta o svuota campi di un'azienda, una persona o un'opportunità |
| Email impostata su **Bozza da verificare** | Prepara l'email, poi aspetta che il mittente approvi quel messaggio esatto |
| Email impostata su **Invia automaticamente** | Invia l'email senza altri clic |

Lo scegli per ogni passaggio email nell'editor, in **Alla scadenza**. Ogni email parte come **Avvisa una persona**.

## Attiva una versione

::::steps
1. Pubblica la sequenza.
2. Apri **Impostazioni** e leggi **Lavoro senza una persona**. Elenca ogni passaggio, quando avviene, il testo e chi può essere iscritto.
3. Come proprietario o amministratore, fai clic su **Attiva la versione 1**. Il numero è quello della versione pubblicata.
4. Se la sequenza invia email, ogni responsabile di iscrizioni fa clic su **Consenti la mia casella** nella stessa pagina.
::::

Nel frattempo le attività di promemoria proseguono come sempre. Una nuova versione richiede la propria attivazione, perché i suoi passaggi possono essere cambiati.

Per ritirare il permesso, fai clic su **Revoca**: questi passaggi si fermano per tutti i record di quella versione. **Non consentire più** ferma solo le email di una casella.

## Come viene inviata l'email

Un'email parte dalla casella del responsabile dell'iscrizione, nei giorni e orari attivi delle **Impostazioni**. Contiene un link per annullare l'iscrizione, e le app di posta che lo supportano mostrano il proprio pulsante per annullarla.

Per un passaggio **Bozza da verificare**, il mittente apre **Destinatari**, legge il messaggio e fa clic su **Approva e metti in coda**.

Un passaggio resta bloccato, con il motivo visibile, quando un controllo non riesce. Per esempio, una casella scollegata, un valore mancante o un indirizzo che ha rinunciato. Correggi la causa, poi il responsabile fa clic su **Verifica di nuovo**.

Se il tuo provider di posta non conferma un'email, Relaticle non la invia mai di nuovo da solo. Guarda nella cartella **Inviati**, poi contrassegnala come inviata o inviala di nuovo.

## Indirizzi soppressi

Nessuna sequenza dello spazio di lavoro scrive a un indirizzo soppresso. Un promemoria per quell'indirizzo diventa comunque un'attività, con un avviso.

| Motivo | Si può revocare? |
|---|---|
| La persona ha fatto clic sul link per annullare l'iscrizione | No |
| Hai scelto **Registra rinuncia** nel menu **Altre azioni** di un'esecuzione | Sì, da un proprietario o un amministratore |
| La sua email è stata respinta in modo definitivo | Sì, da un proprietario o un amministratore |

In **Sequenze**, fai clic su **Indirizzi soppressi** per vedere l'elenco, aggiungere un indirizzo o usare **Revoca** su uno.

## Quando un valore è cambiato nel frattempo

Un passaggio **Modifica del record** non sovrascrive mai un valore che qualcuno ha modificato dopo l'inizio dell'esecuzione. Mostra il valore all'iscrizione, quello attuale e quello che imposterebbe. Il responsabile dell'iscrizione fa clic su **Applica la modifica** o salta il passaggio.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Email | Richiede una casella [Google](/it/help/email-and-calendar/connect-your-google-account) o [Microsoft](/it/help/email-and-calendar/connect-your-microsoft-account) collegata che possa inviare |
| Chiamate e attività | Le fa sempre una persona |
| Modifica del record | Non elimina e non crea mai un record |
| Rela e gli assistenti IA collegati | Possono preparare questi passaggi, ma non attivarli |
| Un proprietario o un amministratore se ne va | Ciò che ha attivato si ferma finché un altro proprietario o amministratore non lo controlla |
