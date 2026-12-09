---
title: Usa le tue email con un assistente IA
description: Rela, l'assistente IA integrato, e Claude o ChatGPT leggono le email che vedi, salvano bozze e inviano. Approvi o puoi annullare ogni invio.
order: 9
updated: "2026-12-06"
related: [help/email-and-calendar/choose-who-sees-your-email, help/ai-assistant/connect-claude-or-chatgpt, help/ai-assistant/approve-what-the-assistant-changes, help/workspace/manage-members-and-roles]
source: ecf46a08b9df
---

Rela, l'assistente IA integrato, legge, prepara e invia email dalla tua casella di posta collegata, e niente parte finché non clicchi **Invia email** sulla sua scheda. Claude o ChatGPT possono fare lo stesso quando li colleghi con l'accesso alle email, e un'email che inviano aspetta almeno {{ fact:email.assistant_hold_minutes }} minuti, così puoi annullarla.

:::who
Invio: {{ fact:roles.can.email.agent_send }} Ogni ruolo può leggere e salvare bozze.
:::

::::steps
1. Collega una casella di posta. Vedi [Collega il tuo account Google](/it/help/email-and-calendar/connect-your-google-account).
2. Chiedi a Rela, per esempio "cosa ha detto Lena sulle tariffe del Q4?", "prepara una risposta che conferma giovedì" o "manda a Lena il nuovo listino prezzi".
3. Per una bozza, controlla la scheda e clicca **Approva**. La bozza finisce in **Bozze** in **Email**.
4. Per un invio, controlla la scheda: la casella di posta, ogni destinatario, l'oggetto, il messaggio e la tua firma. Clicca **Invia email** oppure **Non inviare**.
5. Compare "Email in coda" con **Annulla** per {{ fact:email.undo_seconds }} secondi. Poi l'email parte dalla tua casella di posta quando i tuoi limiti di invio lo consentono.
::::

Ogni email ha la sua scheda e il suo clic. Quando Rela propone un'email insieme ad altre modifiche, approvare il piano salva le altre modifiche, e l'email ti aspetta sulla sua scheda. La scorciatoia da tastiera non ne invia mai una. Inviare una bozza salvata, annullare, riprogrammare e inviare di nuovo un'email non riuscita funzionano allo stesso modo.

## Collega Claude o ChatGPT con l'accesso alle email

1. Se l'assistente è già collegato senza accesso alle email, apri **Token di accesso** dal menu del tuo avatar, trovalo in **Connettori IA** e clicca **Revoca**.
2. Aggiungi di nuovo Relaticle all'assistente, come descrive [Collega Claude o ChatGPT a Relaticle](/it/help/ai-assistant/connect-claude-or-chatgpt).
3. Nella schermata di consenso, scegli lo spazio di lavoro e leggi cosa potrà fare l'assistente. Il tuo ruolo decide l'elenco: **Leggere le email che puoi vedere in questo spazio di lavoro**, **Salvare bozze di email che potrai rivedere** e **Inviare email a tuo nome, dopo un'attesa durante la quale puoi annullare l'invio**.
4. Clicca **Autorizza**.

Un connettore ottiene tutto quell'elenco. Per dare meno a un assistente, usa un token di accesso: seleziona **Lettura email**, **Bozze email** o **Invio email** quando lo crei, oppure clicca l'icona **Autorizzazioni** di un token per cambiarle in seguito.

Quando un assistente collegato invia, ricevi una notifica come "Claude ha messo in coda un'email", con l'oggetto e i destinatari. Clicca lì **Annulla invio**, oppure annullala in **Email**, **Posta in uscita**. Parte non prima di {{ fact:email.assistant_hold_minutes }} minuti dopo, da una casella di posta che hai collegato tu, mai da quella di un collega.

## Cosa può leggere l'assistente

| Livello di condivisione | Cosa riceve l'assistente |
|---|---|
| Le tue email | Tutto, compresi i destinatari in Ccn, a meno che un elenco di bloccati non le nasconda |
| **Accesso completo** | Il mittente, i destinatari in A e Cc, l'oggetto, il testo del messaggio e i nomi degli allegati |
| **Oggetto e partecipanti** | Il mittente, i destinatari in A, l'oggetto e l'orario |
| **Solo partecipanti** | Il mittente, i destinatari in A e l'orario |
| **Privato** | Niente, a meno che il proprietario non condivida l'email con te personalmente |

Compaiono anche le tue bozze e le email che hai in attesa di invio. Le conversazioni interne di un collega restano nascoste, e chiedere le email di un'azienda o di una persona protetta o bloccata non restituisce nulla per quel record. Quando un'email mostra meno di quello che ti serve, [chiedi al collega più accesso](/it/help/email-and-calendar/request-access-to-an-email).

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Destinatari | Fino a {{ fact:mcp.email_max_recipients }} per email tra A, Cc e Ccn |
| Messaggio che scrive | Fino a {{ fact:email.assistant_max_body }} caratteri, in testo semplice o Markdown. Niente immagini e niente allegati. La tua firma predefinita viene aggiunta, a meno che l'assistente non la ometta |
| Messaggio che legge | Tagliato dopo {{ fact:email.assistant_body_limit }} caratteri, e l'assistente viene avvisato. Non legge mai il contenuto di un allegato |
| Attesa | Almeno {{ fact:email.assistant_hold_minutes }} minuti per Claude, ChatGPT o un altro assistente collegato. Rela non ne ha, perché approvi ogni email sulla sua scheda |
| Email in attesa | Gli assistenti che colleghi condividono un tetto di {{ fact:mcp.email_max_due }} tue email in partenza nelle prossime {{ fact:mcp.email_due_window_hours }} ore. Oltre, all'assistente viene detto di aspettare |
| Cambi di ruolo | Se diventi Visualizzatore prima che un'email in attesa parta, non viene inviata |
| Disattivarlo | **Revoca** un connettore, o elimina il token. Le email ancora in attesa non partono: restano in **Posta in uscita** in **Non riuscite**, e **Riprova** le invia a tuo nome. Togliere la spunta da **Invio email** di un token ferma anche le email che ha già messo in coda: non partono e riportano un motivo |

Il testo delle email arriva da mittenti esterni, e un assistente agisce su quello che legge. Dai il permesso di inviare solo a un assistente di cui ti fidi, e annulla tutto quello che non hai chiesto.
