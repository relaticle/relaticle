---
title: Privacy delle email nello spazio di lavoro
description: Proprietari e amministratori bloccano indirizzi e domini per tutti, o proteggono dai colleghi le conversazioni tra loro, in tutte le caselle di posta insieme.
order: 6
updated: "2026-12-06"
related: [help/email-and-calendar/choose-who-sees-your-email, help/workspace/manage-members-and-roles, help/email-and-calendar/connect-your-google-account]
source: 9de8f895c25a
---

Proprietari e amministratori elencano indirizzi e domini in **Impostazioni dello spazio di lavoro**, **Email e calendario**, **Visibilità delle email**. Con **Bloccato** le loro email e riunioni sono nascoste a tutti, con **Protetto** solo le conversazioni tra indirizzi protetti, e solo ai colleghi che non ne hanno fatto parte.

:::who
{{ fact:roles.can.email.manage }}
:::

::::steps
1. Apri **Impostazioni dello spazio di lavoro**, poi **Email e calendario**, poi **Visibilità delle email**.
2. Clicca **Aggiungi contatti**.
3. Inserisci gli **Indirizzi email**, oppure i domini in **Domini**, premendo Invio dopo ciascuno.
4. Attiva **Includi sottodomini** per coprire anche indirizzi come `user@mail.example.com` quando aggiungi `example.com`.
5. Clicca **Invia**. Le nuove voci sono **Protetto**. Per rendere una voce **Bloccato**, clicca il suo livello nella riga e scegli **Bloccato**.
::::

![La scheda Visibilità delle email con le schede Account, Visibilità delle email e Creazione dei record a sinistra, che elenca le due voci predefinite di sistema come protette](/help-assets/email-and-calendar/set-workspace-email-privacy-1.png)

## Protetto o Bloccato

- **Protetto**: nascosto ai colleghi solo quando tutti i partecipanti dell'email, o tutti i partecipanti della riunione, sono protetti. Il proprietario della casella di posta continua a vederlo, e così chi è tra i partecipanti della riunione. Una conversazione che include anche qualcuno non protetto resta visibile.
- **Bloccato**: nascosto a tutti, compreso il proprietario della casella di posta, quando quell'indirizzo compare nell'email o nell'evento.

Una persona o un'azienda con un indirizzo protetto o bloccato mostra "Niente da mostrare qui" nelle schede **Email** e **Riunioni**, anche per le conversazioni che includono altre persone.

Gli indirizzi dei tuoi membri e i loro domini di lavoro sono protetti fin dall'inizio. Quelle righe riportano **Predefinito di sistema** e valgono sempre. **Elimina**, l'icona del cestino in una riga, rimuove una voce che hai aggiunto tu.

## Decidi quali record crea la sincronizzazione

In **Creazione dei record**, la scelta in **Creazione automatica dei record** decide cosa succede quando un'email o un evento sincronizzato coinvolge qualcuno che non è ancora nel tuo CRM:

| Modalità | Cosa viene creato |
|---|---|
| **Tutti i contatti** | Una persona per chiunque compaia nelle email e negli eventi del calendario dei membri |
| **Creazione selettiva dei contatti** | Una persona solo per chi ha ricevuto un'email da un membro, o compare negli eventi del calendario di un membro |
| **Nessuno** | Niente. Email ed eventi si collegano comunque ai record che crei tu |

**Creazione selettiva dei contatti** è contrassegnata come **Consigliato** ed è il punto di partenza di un nuovo spazio di lavoro. Tiene fuori dal tuo CRM newsletter e posta in entrata non richiesta.

**Crea automaticamente i record delle aziende** aggiunge un'azienda in base al dominio email di una nuova persona. Non è disponibile quando la modalità è **Nessuno**. Clicca **Salva** per applicare la scelta.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Domini che inserisci | Un valore che non è un dominio viene rifiutato con un messaggio come `"acme" non è un dominio. Inseriscine uno come acme.com.` |
| Indirizzi che inserisci | Ognuno deve essere un indirizzo email valido, altrimenti "Il campo indirizzi email deve essere un indirizzo email valido." blocca il salvataggio |
| Record mai creati | I domini email dei tuoi membri, i domini di posta gratuita come gmail.com per le aziende, e i mittenti automatici come gli indirizzi no-reply |
| Un cambio di modalità | Vale solo per le email e gli eventi sincronizzati dopo. I record già creati restano |
| Una sola casella di posta | Un membro nasconde dei mittenti solo dalla sua casella con il suo **Elenco dei bloccati della casella**, vedi [Scegli chi vede le tue email](/it/help/email-and-calendar/choose-who-sees-your-email) |
