---
title: Invia una sola email a molte persone
description: Seleziona persone o aziende, clicca Invia email e scrivi un messaggio. Ogni persona riceve una copia separata, con i tag di unione compilati per lei.
order: 4
updated: "2026-12-06"
related: [help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/connect-your-google-account, help/records/people-records]
source: 8987434b1d26
---

Seleziona persone o aziende nel loro elenco e clicca **Invia email** per scrivere un messaggio che arriva a ogni persona come email separata. Fino a {{ fact:email.max_queued }} delle tue email possono essere in attesa di invio nello stesso momento, e partono al massimo {{ fact:email.default_hourly_limit }} all'ora e {{ fact:email.default_daily_limit }} al giorno, a meno che tu non abbia cambiato i limiti del tuo account.

::::steps
1. Apri **Persone** o **Aziende**.
2. Seleziona i record che vuoi raggiungere.
3. Clicca **Invia email** nella barra che compare. Se scegli aziende, l'email va alle persone di quelle aziende.
4. L'editor si apre come **Nuovo invio massivo** con i destinatari elencati. **Aggiungi destinatari** ne aggiunge altri.
5. Scrivi l'**Oggetto** e il messaggio. **Inserisci variabile** aggiunge un tag di unione come **Full name** o **Company**, compilato per ogni persona.
6. Clicca **Invia email**. Il pulsante mostra quante email partiranno, e "Invio massivo in coda" lo conferma.
::::

Nessuno vede gli altri destinatari. **Invia email** compare nella barra quando hai una casella di posta collegata che può inviare.

Puoi anche partire da una qualsiasi nuova email: attiva **Invio massivo** nell'editor e aggiungi lì i destinatari.

## Riusa un messaggio con un modello

Scrivi il messaggio, poi clicca **Usa modello** e **Salva come modello** nell'editor. Inserisci un **Nome del modello** e attiva **Condividi con lo spazio di lavoro** per farlo usare a tutti. **Modelli** in **Email** li elenca, e **Nuovo modello** ne crea uno da zero.

## Segui l'invio

Un invio massivo aspetta nella tua posta in uscita e parte quando i limiti di invio lo consentono, quindi uno grande può richiedere ore. Apri **Email**, poi **Posta in uscita**, per seguirlo, e seleziona le email e clicca **Annulla selezionate** per fermare quelle non ancora partite. Per cambiare i limiti, clicca l'account in **Impostazioni dello spazio di lavoro**, **Email e calendario**, e impostali in **Generali**. Un limite vuoto usa il valore predefinito.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Chi la riceve | Il primo indirizzo email di ogni persona, una volta per indirizzo. Le persone senza indirizzo vengono saltate, e "Alcuni destinatari sono stati esclusi" dice quante |
| Nessun destinatario | Compare "Nessun destinatario valido" quando nessuna delle persone selezionate ha un indirizzo email |
| Velocità di invio | {{ fact:email.default_hourly_limit }} all'ora e {{ fact:email.default_daily_limit }} al giorno per account, a meno che tu non imposti limiti tuoi |
| Dimensione di un invio | Fino a {{ fact:email.max_queued }} delle tue email possono attendere nella posta in uscita nello stesso momento. Un invio massivo che supererebbe questo numero non viene messo in coda affatto, e "Impossibile mettere in coda l'email" spiega perché |
| Allegati | Gli stessi per ogni copia. Ogni file fino a {{ fact:email.max_attachment_size }}, tutti insieme fino a {{ fact:email.max_attachments_total }}. Una casella di posta Microsoft ne consente meno, vedi [Collega il tuo account Microsoft](/it/help/email-and-calendar/connect-your-microsoft-account#limiti-e-cosa-non-è-possibile) |
| Oggetto | Obbligatorio, fino a {{ fact:email.subject_max_length }} caratteri |
| **Nome del modello** | Fino a {{ fact:email.template_name_max_length }} caratteri |
| Annulla | Un invio massivo non si può annullare con Annulla. Annulla quello che è ancora in coda in **Posta in uscita** |
