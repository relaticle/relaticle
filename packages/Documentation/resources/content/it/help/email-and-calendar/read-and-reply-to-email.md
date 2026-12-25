---
title: Leggi e rispondi alle email su un record
description: Apri la scheda Email di un'azienda, una persona o un'opportunità per leggere le email che puoi vedere, poi rispondi, inoltra o scrivi una nuova email.
order: 3
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-google-account, help/email-and-calendar/send-email-to-many-people, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/request-access-to-an-email]
source: 6998d8f35369
---

Apri un'azienda, una persona o un'opportunità e clicca la sua scheda **Email** per leggere le conversazioni sincronizzate di cui fa parte, nei limiti del livello di condivisione di ogni casella di posta. Apri un'email e clicca **Rispondi**, **Rispondi a tutti** o **Inoltra**, oppure clicca **Scrivi email** in cima al record per scriverne una nuova.

::::steps
1. Apri il record e clicca la sua scheda **Email**. **Cerca email…** restringe l'elenco.
2. Clicca una riga per aprire l'email. Il lettore mostra il mittente e i destinatari, più il messaggio e gli allegati quando il tuo accesso lo consente.
3. Clicca **Rispondi**, **Rispondi a tutti** o **Inoltra**.
4. Scrivi il messaggio e clicca **Invia email**. Compare "Email in coda" con **Annulla** per {{ fact:email.undo_seconds }} secondi, poi l'email parte dalla tua casella di posta quando i tuoi limiti di invio lo consentono.
::::

![La scheda Email di una persona con quattro conversazioni, due visibili per intero e due dalla casella di posta di un collega con un pulsante per richiedere l'accesso](/help-assets/email-and-calendar/read-and-reply-to-email-1.png)

## Cosa mostra una riga

Ogni riga mostra l'oggetto, i partecipanti, la prima riga del messaggio e la casella di posta da cui è arrivata, come **tramite** e un nome. Relaticle mette un'email su una persona il cui indirizzo email compare nell'email, e su un'azienda il cui dominio compare.

Una riga dalla casella di posta di un collega mostra solo quello che il collega condivide. Un oggetto nascosto appare come **(oggetto nascosto)**, e **Richiedi l'accesso a** con il suo nome gli chiede di più. Vedi [Richiedi a un collega l'accesso a un'email](/it/help/email-and-calendar/request-access-to-an-email).

Sulle tue email, il lettore ha anche **Condivisione**, che decide chi può vedere quella singola email, e **Riassumi conversazione**, che scrive un riassunto con l'IA quando puoi vedere il messaggio.

## Scrivi una nuova email

Clicca **Scrivi** nella scheda **Email**, oppure **Scrivi email** in cima al record. **A** parte con l'indirizzo email della persona. Su un'azienda è una persona di quell'azienda, e su un'opportunità il suo **Referente**. Resta vuoto se non c'è nessuno.

- **Da** sceglie l'account collegato da cui inviare. **Cc** e **Ccn** aggiungono i rispettivi campi.
- **Inserisci variabile** aggiunge un tag di unione: **Full name**, **Company**, **Phone number**, **Job title**, **LinkedIn** o **Today's date**.
- **Allega file**, **Firma** e **Usa modello** si trovano sotto il messaggio.

Se chiudi l'editor prima di inviare, il messaggio viene salvato come bozza. Senza una casella di posta collegata, **Scrivi email** apre **Email e calendario** così puoi collegarne una.

## Aggiungi una firma

Nell'editor, clicca **Firma**, poi **Nuova firma**. Inserisci il **Nome della firma** e la **Firma**, e attiva **Usa come firma predefinita** per aggiungerla a ogni email inviata da quell'account. Anche la scheda **Firme** dell'account in **Impostazioni dello spazio di lavoro** le elenca e le modifica.

## Segui quello che hai inviato

**Email** nella barra laterale ha tre schede per la tua posta in uscita:

- **Bozze**: i messaggi che hai chiuso prima di inviarli. **Continua a scrivere** ne riapre uno.
- **Posta in uscita**: le email in attesa di partire, sotto **In coda**, **Programmate**, **Invio in corso**, **Non riuscite** e **Inviate nelle ultime 24 ore**. **Annulla** ferma un'email in coda, **Riprogramma** cambia la sua **Data e ora di invio**, e **Riprova** invia di nuovo un'email non riuscita. Anche le email che una [sequenza](/it/help/sequences/let-steps-run-without-a-person) invia dalla tua casella aspettano qui. Se ne annulli una, la sequenza va in pausa per quella persona.
- **Modelli**: i messaggi salvati per riusarli.

Se l'editor mostra "Relaticle non può ancora inviare da questo account.", l'account è stato collegato senza l'accesso per l'invio. Clicca **Concedi l'autorizzazione** e consentilo su Google o Microsoft.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Oggetto | Obbligatorio, fino a {{ fact:email.subject_max_length }} caratteri |
| Messaggio | Obbligatorio. Se invii un messaggio vuoto compare "Scrivi un messaggio prima dell'invio." |
| Allegati | Ogni file fino a {{ fact:email.max_attachment_size }}, tutti insieme fino a {{ fact:email.max_attachments_total }}. Una casella di posta Microsoft ne consente meno, vedi [Collega il tuo account Microsoft](/it/help/email-and-calendar/connect-your-microsoft-account#limiti-e-cosa-non-è-possibile) |
| Annulla | {{ fact:email.undo_seconds }} secondi dopo **Invia email**. Dopo, **Annulla** in **Posta in uscita** la ferma finché è ancora in attesa |
| Posta in uscita | Fino a {{ fact:email.max_queued }} delle tue email possono essere in attesa di invio nello stesso momento, comprese quelle programmate. Oltre, l'invio mostra "Impossibile mettere in coda l'email" |
| **Nome della firma** | Fino a {{ fact:email.signature_name_max_length }} caratteri |
| Email di un altro membro | Solo al livello che condivide. Non puoi rispondere da una casella di posta che non è tua |
