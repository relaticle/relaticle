---
title: Collega il tuo account Google
description: In Impostazioni dello spazio di lavoro, Email e calendario, clicca Collega account Google e Gmail e Google Calendar si sincronizzano sui tuoi record.
order: 1
updated: "2026-12-25"
related: [help/email-and-calendar/connect-your-microsoft-account, help/email-and-calendar/choose-who-sees-your-email, help/email-and-calendar/read-and-reply-to-email, help/email-and-calendar/see-meetings-and-link-them-to-records]
source: 7e76453318db
---

Apri **Impostazioni dello spazio di lavoro**, poi **Email e calendario**, e clicca **Collega account Google**. Concedi l'accesso che Google elenca, e Relaticle importa quella casella di posta e il suo calendario in background mentre continui a lavorare.

::::steps
1. Clicca il nome dello spazio di lavoro in cima alla barra laterale e scegli **Impostazioni dello spazio di lavoro**.
2. Apri la scheda **Email e calendario**. Si apre su **Account**.
3. Clicca **Collega account Google**. La pagina **Email**, la scheda **Email** di un record e il pannello **Riunioni** in **Home** mostrano lo stesso pulsante finché non colleghi una casella di posta.
4. Scegli l'account su Google e concedi l'accesso che elenca.
5. Google ti riporta su Relaticle. L'account compare con **Sincronizzazione in corso** e una percentuale, poi con **Sincronizzato** quando l'importazione è al passo.
::::

![La scheda Account in Email e calendario, con un account Google collegato contrassegnato come predefinito e sincronizzato, sopra i pulsanti per collegare un account Google e un account Microsoft](/help-assets/email-and-calendar/connect-your-google-account-1.png)

## Cosa chiede Relaticle a Google

- **Read your email**, così i messaggi compaiono sui tuoi record.
- **Send email**, così quello che scrivi in Relaticle parte dal tuo indirizzo.
- **See and change your calendar events**, così le riunioni compaiono e la tua risposta a un invito arriva al tuo calendario.

La prima importazione copre l'intera casella di posta. Salta le bozze e le categorie **Promotions**, **Social**, **Forums** e **Updates**. I messaggi dei moduli di contatto arrivati in **Updates** negli ultimi 90 giorni vengono comunque importati. Dopo, le nuove email e i nuovi eventi continuano ad arrivare.

Quello che il tuo spazio di lavoro vede di ogni email segue il livello di condivisione della casella. Un nuovo spazio di lavoro parte da **Solo partecipanti**. Per condividere meno, [cambia il livello](/it/help/email-and-calendar/choose-who-sees-your-email) dopo aver collegato la casella. La modifica vale anche per le email già sincronizzate.

## Gestisci un account collegato

Clicca la riga dell'account per aprirne le impostazioni, che hanno tre schede:

- **Generali** contiene **Condivisione delle email**, **Sincronizza posta in arrivo**, **Sincronizza posta inviata**, **Limite di invio orario** e **Limite di invio giornaliero**.
- **Elenco dei bloccati della casella** nasconde le email di indirizzi e domini solo in questa casella.
- **Firme** contiene le firme per le email che invii da questo account.

Il menu **Gestisci** in fondo alla riga offre **Imposta come predefinito**, **Ricollega** e **Disconnetti account**. **Imposta come predefinito** sceglie l'account da cui invia l'editor quando ne hai più di uno.

Se la riga mostra **Da ricollegare**, Google non accetta più l'accesso salvato. Clicca **Ricollega** nel menu **Gestisci** e concedi di nuovo l'accesso.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Caselle di posta per spazio di lavoro | Il tuo piano può limitarle. Al limite, i pulsanti lasciano il posto a "Limite di caselle di posta raggiunto" e a un pulsante **Aggiorna piano** |
| Invio | **Limite di invio orario** e **Limite di invio giornaliero** per account. Se li lasci vuoti, valgono {{ fact:email.default_hourly_limit }} all'ora e {{ fact:email.default_daily_limit }} al giorno |
| Invio dalle sequenze | Una [sequenza](/it/help/sequences/let-steps-run-without-a-person#quando-partono-le-email) di follow-up usa al massimo tre quarti di un limite che inserisci tu, così resta spazio per le email che scrivi personalmente |
| La tua casella di posta | Relaticle non modifica, etichetta né elimina mai i messaggi su Google. Nel tuo calendario cambia solo la tua risposta a un invito |
| Un solo spazio di lavoro | L'account appartiene allo spazio di lavoro in cui l'hai collegato. Per usarlo in un altro spazio di lavoro, collegalo anche lì |
| **Disconnetti account** | Ferma la sincronizzazione, elimina l'accesso che Relaticle aveva e rimuove le firme dell'account e il suo elenco dei bloccati della casella. Relaticle chiede anche a Google di revocare l'autorizzazione, a meno che lo stesso account Google non sia ancora collegato in un altro spazio di lavoro |
