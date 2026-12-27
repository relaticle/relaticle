---
title: Gestisci il tuo profilo
description: Apri Impostazioni nel menu del tuo avatar per cambiare nome, email, foto, lingua, password e metodi di accesso, in ogni spazio di lavoro.
order: 4
updated: "2026-12-24"
related: [help/workspace/manage-members-and-roles, help/tasks-and-notes/work-with-tasks]
source: '927e40852378'
---

Apri **Impostazioni** nel menu dietro il tuo avatar per cambiare nome, email, foto, fuso orario, lingua, password e metodi di accesso. Queste impostazioni appartengono a te, non a uno spazio di lavoro, quindi ti seguono in ogni spazio di lavoro in cui entri.

::::steps
1. Fai clic sul tuo avatar in alto a destra, poi su **Impostazioni**. Si apre la scheda **Profilo**.
2. Cambia **Foto**, **Nome**, **Email**, **Fuso orario** o **Lingua**.
3. Fai clic su **Salva**.
::::

## Informazioni del profilo

Ritaglia una nuova foto nell'editor, oppure fai clic su **Rimuovi foto** per tornare alle tue iniziali. Una nuova email ti chiede di confermare la tua identità, poi invia un link di verifica al nuovo indirizzo. La modifica vale quando apri quel link.

**Fuso orario** decide come vedi ogni data e ora nell'app, e ogni membro ha il proprio. **Lingua** imposta la lingua dell'app, delle tue email e delle tue notifiche.

**Aspetto**, una scheda accanto a **Profilo**, sceglie un **Tema** chiaro, scuro o di sistema e un **Colore di accento** per il browser che stai usando.

## Password

Nella scheda **Sicurezza**, digita una **Nuova password**, confermala, poi fai clic su **Salva** e conferma la tua identità. Un account che accede solo con Google o Microsoft mostra **Imposta password** nello stesso punto. Cambiare o reimpostare la password ti disconnette dagli altri dispositivi. Dopo una reimpostazione, Relaticle ti invia via email gli altri metodi di accesso del tuo account.

## Passkey

Una passkey ti fa accedere con Face ID, Touch ID o il blocco schermo del dispositivo invece che con una password. **Passkey** elenca le tue, con la data in cui ognuna è stata aggiunta e l'ultimo utilizzo.

**Aggiungi passkey** conferma che sei tu, poi passa al browser o al gestore di password per creare la chiave. Relaticle le dà il nome dell'autenticatore che riconosce, e **Rinomina** ti permette di chiamarla come il dispositivo. **Rimuovi** toglie una passkey dal tuo account, ma non il tuo ultimo metodo di accesso. Prima aggiungi un'altra passkey, imposta una password o collega Google o Microsoft.

Al prossimo accesso inserisci la tua email e continua: la richiesta della passkey compare da sola.

## Account di accesso

**Account di accesso** elenca gli account Google e Microsoft che aprono il tuo account Relaticle. **Aggiungi accesso con Google** e **Aggiungi accesso con Microsoft** confermano che sei tu, poi ti fanno scegliere un account. Puoi collegarne diversi, per esempio un account Google personale e uno di lavoro.

Cambiare email non cambia questi account. Se il nuovo indirizzo ha un proprio account Google, collegalo qui prima di usarlo per accedere. Con **Scollega** un account non ti fa più accedere, ma il tuo ultimo metodo di accesso resta. Relaticle ti invia un'email ogni volta che un account viene collegato o scollegato.

Questi account servono solo per accedere. Per sincronizzare una casella, [collega il tuo account Google](/it/help/email-and-calendar/connect-your-google-account) in **Impostazioni dello spazio di lavoro**.

Se non puoi più usare il tuo account Google o Microsoft, inserisci la tua email nella pagina di accesso e scegli **Reimposta la password**.

## Conferma che sei tu

Le modifiche sensibili ti chiedono di confermare la tua identità con una passkey, la password, oppure Google o Microsoft se accedi così. Con una password o un provider inserisci anche un codice dell'autenticatore quando l'autenticazione a due fattori è attiva.

## Autenticazione a due fattori

In **Autenticazione a due fattori**, fai clic su **Attiva**, conferma la tua identità, scansiona il codice con l'app di autenticazione e inserisci il suo codice a sei cifre. Salva i codici di recupero prima di chiudere la finestra.

Accedere con una passkey vale come autenticazione a due fattori. Quando è attiva, accedere con password, Google o Microsoft chiede anche un codice dell'autenticatore, e un codice di recupero lo sostituisce quando non puoi usare l'app.

## Sessioni del browser

**Sessioni del browser** elenca i dispositivi e i browser in cui hai effettuato l'accesso, con la loro ultima attività. **Esci dalle altre sessioni del browser** ti disconnette da tutti tranne il dispositivo che stai usando. Se hai dimenticato di uscire su un computer condiviso, avvialo da un altro dispositivo.

Su un'installazione self-hosted che salva le sessioni in Redis, non può chiudere le altre sessioni. Ognuna termina dopo due ore di inattività, la durata predefinita della sessione, quindi cambia la password per disconnettere subito un dispositivo.

## Notifiche

La scheda **Notifiche** attiva o disattiva il riepilogo giornaliero delle attività in scadenza e scadute, e sceglie gli avvisi nell'app o via email per le assegnazioni di attività, le richieste di accesso alle email e le email condivise. [Crea e assegna un'attività](/it/help/tasks-and-notes/work-with-tasks) spiega gli avvisi sulle attività.

## Elimina il tuo account

Per chiedere l'eliminazione dell'account, scrivi a [privacy@relaticle.com](mailto:privacy@relaticle.com) o [contattaci](/it/contact). Per un'installazione self-hosted, contatta la persona che la gestisce.

Quando **Elimina account** compare in fondo a **Profilo**, puoi programmare l'eliminazione da solo. Digita l'email del tuo account, conferma la tua identità e l'eliminazione viene programmata tra {{ fact:deletion.grace_days }} giorni. Accedi in quel periodo e scegli **Mantieni il mio account** per annullarla.

Dopo il periodo di tolleranza il tuo account viene rimosso per sempre, con ogni spazio di lavoro di cui sei proprietario e i suoi record. I record che hai aggiunto negli spazi di lavoro di altri restano.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Nome | Non può contenere un link web. Un semplice dominio come `acme.com` va bene |
| Nuova email | Vale solo dopo che apri il link di verifica inviato a quell'indirizzo |
| Ultimo metodo di accesso | Non si può rimuovere. Prima aggiungi una passkey, imposta una password o collega Google o Microsoft |
| **Elimina account** | Compare solo dove l'installazione lo attiva. Altrimenti scrivici o contattaci |
| Spazi di lavoro di cui sei proprietario con altri membri | Bloccano l'eliminazione dell'account finché non rimuovi i membri o elimini quegli spazi di lavoro |
| Spazio di lavoro con un piano fatturato da Relaticle | Blocca l'eliminazione dell'account finché non chiudiamo il piano |
| Periodo di tolleranza per l'eliminazione | {{ fact:deletion.grace_days }} giorni |
