---
title: Collega il tuo account Microsoft
description: In Impostazioni dello spazio di lavoro, Email e calendario, clicca Collega account Microsoft e posta e calendario Outlook si sincronizzano sui tuoi record.
order: 2
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-google-account, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/see-meetings-and-link-them-to-records]
source: 6789dd7b101e
---

Apri **Impostazioni dello spazio di lavoro**, poi **Email e calendario**, e clicca **Collega account Microsoft**. Accedi a Microsoft e accetta l'accesso che elenca, e Relaticle importa in background quella casella di posta Outlook o Microsoft 365 e il suo calendario.

::::steps
1. Clicca il nome dello spazio di lavoro in cima alla barra laterale e scegli **Impostazioni dello spazio di lavoro**.
2. Apri la scheda **Email e calendario**. Si apre su **Account**.
3. Clicca **Collega account Microsoft**. La pagina **Email**, la scheda **Email** di un record e il pannello **Riunioni** in **Home** mostrano lo stesso pulsante finché non colleghi una casella di posta.
4. Accedi a Microsoft e accetta l'accesso che elenca.
5. Microsoft ti riporta su Relaticle. L'account compare con **Sincronizzazione in corso** e una percentuale, poi con **Sincronizzato** quando l'importazione è al passo.
::::

![La scheda Account in Email e calendario, con un account Microsoft collegato contrassegnato come predefinito e sincronizzato, sopra i pulsanti per collegare un account Google e un account Microsoft](/help-assets/email-and-calendar/connect-your-microsoft-account-1.png)

In un'installazione self-hosted, il pulsante compare quando il client Microsoft è configurato. La [Guida al self-hosting](/it/developers/self-hosting) elenca le impostazioni.

## Cosa chiede Relaticle a Microsoft

- **Read your mail**, così i messaggi compaiono sui tuoi record.
- **Send mail as you**, così quello che scrivi in Relaticle parte dal tuo indirizzo.
- **Read and update your calendar**, così le riunioni compaiono e la tua risposta a un invito arriva al tuo calendario.
- **Read your profile**, così Relaticle sa quale indirizzo ha collegato.
- **Keep this access**, così la sincronizzazione continua anche quando sei disconnesso da Microsoft.

## Quali cartelle si sincronizzano

Si sincronizzano tutte le cartelle di posta, comprese le cartelle dentro la Posta in arrivo e quelle in cui una regola sposta i messaggi. Relaticle esclude **Drafts**, **Junk Email**, **Deleted Items**, **Outbox**, **Clutter**, **Conversation History** e **Sync Issues**, insieme a tutte le cartelle al loro interno.

Quello che il tuo spazio di lavoro vede di ogni email segue il livello di condivisione della casella, che in un nuovo spazio di lavoro parte da **Solo partecipanti**. Per condividere meno, [cambia il livello](/it/help/email-and-calendar/choose-who-sees-your-email) dopo aver collegato la casella. La modifica vale anche per le email già sincronizzate.

Un account Microsoft ha le stesse impostazioni e lo stesso menu **Gestisci** di un account Google. Vedi [Gestisci un account collegato](/it/help/email-and-calendar/connect-your-google-account#gestisci-un-account-collegato).

## Se Microsoft chiede l'approvazione di un amministratore

Alcune organizzazioni permettono solo a un amministratore di approvare una nuova app. Chiedi all'amministratore di Microsoft 365 di approvare Relaticle, poi collega di nuovo l'account. Se in seguito la riga mostra **Da ricollegare**, clicca **Ricollega** nel menu **Gestisci** e accetta di nuovo l'accesso.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Caselle di posta per spazio di lavoro | Il tuo piano può limitarle. Al limite, i pulsanti lasciano il posto a "Limite di caselle di posta raggiunto" e a un pulsante **Aggiorna piano** |
| Allegati che invii | Ogni file sotto {{ fact:email.microsoft_max_attachment_size }}, e un totale più piccolo quanto più il messaggio è lungo. Un'email più grande viene rifiutata quando la invii |
| Invio | **Limite di invio orario** e **Limite di invio giornaliero** per account. Se li lasci vuoti, valgono {{ fact:email.default_hourly_limit }} all'ora e {{ fact:email.default_daily_limit }} al giorno |
| Invio dalle sequenze | Una [sequenza](/it/help/sequences/let-steps-run-without-a-person#quando-partono-le-email) di follow-up usa al massimo tre quarti di un limite che inserisci tu, così resta spazio per le email che scrivi personalmente |
| La tua casella di posta | Relaticle non modifica, sposta né elimina mai i messaggi su Microsoft. Nel tuo calendario cambia solo la tua risposta a un invito |
| Un solo spazio di lavoro | L'account appartiene allo spazio di lavoro in cui l'hai collegato. Per usarlo in un altro spazio di lavoro, collegalo anche lì |
| **Disconnetti account** | Ferma la sincronizzazione ed elimina l'accesso che Relaticle aveva. Microsoft elenca ancora Relaticle tra le app che hai approvato, quindi rimuovilo nelle impostazioni del tuo account Microsoft per revocare quell'approvazione |
