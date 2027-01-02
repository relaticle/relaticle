---
title: Approva le modifiche proposte da Rela
description: Rela prepara ogni creazione, modifica o eliminazione come scheda, e nulla viene salvato finché non approvi. Prima puoi cambiare o escludere un valore.
order: 2
updated: "2026-12-25"
related: [help/ai-assistant/ask-questions-about-your-data, help/getting-started/use-custom-attributes, help/email-and-calendar/use-your-email-with-an-ai-assistant]
source: b34da8bb0a4d
---

Rela, l'assistente IA integrato, non scrive mai nel tuo CRM di propria iniziativa: ogni creazione, aggiornamento o eliminazione che prepara resta in attesa su una scheda al posto della casella del messaggio. Nulla viene salvato finché non fai clic su **Approva**, e prima puoi modificare un valore o escluderlo.

:::who
{{ fact:roles.can.records.update }} L'approvazione esegue la modifica per tuo conto, con i permessi del tuo ruolo.
:::

::::steps
1. Chiedi a Rela una modifica, ad esempio "crea un'attività di follow-up per Acme" o "sposta questa opportunità in Negotiation".
2. Leggi la scheda. Elenca ogni record con tutti i valori che imposta, e un aggiornamento mostra il vecchio valore barrato accanto a quello nuovo.
3. Per correggere un valore, fai clic sulla matita accanto, modificalo e fai clic su **Salva**.
4. Per escludere qualcosa, passa il mouse su un campo, una riga o un record e fai clic sulla sua **×**. Resta sulla scheda, barrato, e **Mantieni** lo ripristina.
5. Fai clic su **Approva** oppure premi `⌘↵`. Fai clic su **Scarta** per non scrivere nulla.
::::

![Una scheda di proposta per creare l'attività Send updated proposal to Figma, con titolo, azienda e opportunità collegate, assegnatario, stato, scadenza e priorità, e i pulsanti Scarta e Approva](/help-assets/ai-assistant/approve-what-the-assistant-changes-1.png)

Il pulsante conta ciò che scrive, ad esempio **Approva 3 modifiche**, e un'eliminazione si legge in rosso **Elimina 2 attività**. Rela può impostare qualsiasi campo che potresti impostare nel modulo del record, compresi gli attributi personalizzati del tuo spazio di lavoro, e ognuno compare sulla scheda.

## Gruppi e piani

"Aggiungi queste cinque persone dai miei appunti della riunione" arriva come un'unica scheda con tutte e cinque. Escludi quelle che non vuoi e approva le altre. Le eliminazioni funzionano allo stesso modo.

Una richiesta che richiede più modifiche collegate, come una nuova azienda con una persona e un'attività associate, arriva come un unico piano che approvi una volta sola. Un record che il piano crea e a cui un altro passaggio si collega è contrassegnato come **nuovo**. Se escludi quel record, escludi anche i passaggi collegati a esso: la scheda li elenca, con **Mantieni** per ripristinarli.

## Quando qualcuno ha modificato il record nel frattempo

Se qualcuno modifica un campo dopo che Rela ha proposto di cambiarlo, la scheda indica chi l'ha modificato, con quale valore e quando. In quel caso l'approvazione richiede un clic, mai la tastiera, e su un singolo aggiornamento il pulsante diventa **Sovrascrivi**. Escludi quel campo per mantenere il suo valore (in un gruppo o in un piano, escludi quel record), oppure scarta la proposta. Una modifica a un campo che la proposta non tocca non cambia nulla.

Se la modifica arriva mentre la scheda è aperta, il tuo primo clic mostra la modifica invece di approvare. Fai di nuovo clic dopo averla letta.

## Email e inviti

Un'email si approva da sola. La sua scheda mostra tutti i destinatari e l'intero messaggio, e il suo pulsante dice **Invia email**. Un piano la elenca come "Poi invia l'email" e non la invia mai insieme agli altri passaggi: dopo che hai approvato il piano, l'email ha la scheda tutta per sé. Vedi [Usa la tua email con un assistente IA](/it/help/email-and-calendar/use-your-email-with-an-ai-assistant).

Anche invitare qualcuno nel tuo spazio di lavoro gli invia un'email, quindi un invito ha il proprio pulsante **Invia invito**.

Anche iscrivere persone a una [sequenza](/it/help/sequences/enroll-people-in-a-sequence) che invia email da sola si approva a parte.

## Dopo la tua decisione

La scheda scompare e la conversazione conserva una ricevuta, ad esempio **3 modifiche applicate**, con una riga per ogni record che vi rimanda. Ciò che hai escluso appare barrato. Una proposta scartata lascia una riga grigia, e la più recente offre **Proponi di nuovo**.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Record in una scheda | {{ fact:chat.max_batch_size }} |
| Passaggi collegati in un piano | {{ fact:chat.max_plan_steps }} |
| Quanto attende una scheda | {{ fact:chat.proposal_expiry_hours }} ore, oppure {{ fact:chat.setup_proposal_expiry_days }} giorni nella chat di configurazione dello spazio di lavoro. Poi la sua riga indica **scaduto**, e **Proponi di nuovo** crea una nuova scheda |
| Approvazione da tastiera | Non per eliminazioni, email, inviti o sovrascritture, che richiedono un clic |
| Scrivere in chat mentre una scheda attende | La scheda prende il posto della casella del messaggio, quindi prima approvala o scartala. Non puoi rigenerare una risposta la cui scheda è in attesa |
| Record collegati | Eliminare un record non elimina mai i record collegati a esso |
| Definizioni degli attributi personalizzati | Crearle e modificarle dalla chat segue la pagina **Attributi personalizzati**. {{ fact:roles.can.fields.manage }} |
