---
title: Lavora sui passaggi
description: Vedi chi è a quale passaggio, registra com'è andata, rispondi a una domanda su una risposta e metti in pausa, riassegna o interrompi una o più persone.
order: 3
updated: "2026-12-27"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/see-the-results-of-a-sequence, help/tasks-and-notes/work-with-tasks]
source: 324f371e6407
---

Apri la sequenza, fai clic su **Destinatari** e scegli una persona. Vedi il passaggio attuale, quelli che mancano e ciò che è già successo.

:::who
{{ fact:roles.can.records.create }}
:::

![La scheda Destinatari di una sequenza. Il passaggio attuale di una persona è un'attività per chiamarla, con i pulsanti Fatto e Contatto avvenuto, sopra l'elenco dei passaggi](/help-assets/sequences/work-through-the-steps-1.png)

## Registra com'è andata

- Per un'email, inviala dalla tua casella collegata. Relaticle la trova e chiude il passaggio per te.
- Per un'attività, come una chiamata o un preventivo, fai clic su **Fatto**.
- Quando hai raggiunto la persona in qualsiasi modo, fai clic su **Contatto avvenuto**. Questo termina l'esecuzione, qualunque sia il passaggio.

Se l'hai inviata da una casella non collegata, fai clic su **Registra email inviata**.

Quando fai clic su uno di questi pulsanti, indica quando l'hai fatto in **Quando è successo** e conferma. L'attesa successiva parte da quel momento.

Puoi anche segnare l'attività come completata in **Attività**. Questo registra il passaggio per te. Quando un passaggio termina senza essere stato fatto, la sua attività esce dal tuo elenco e resta nella cronologia dell'esecuzione.

## Cambia l'esecuzione di una persona

**Metti in pausa** e **Riprendi** sono accanto al passaggio attuale. Un pulsante che non entra nella riga si sposta in **Altre azioni**. **Salta passaggio**, **Riassegna**, **Registra rinuncia** e **Interrompi** sono in **Altre azioni**. Finché un'email aspetta l'approvazione o un passaggio è bloccato, anche **Salta passaggio** è un pulsante. Per mettere in pausa o interrompere serve un motivo.

## Cambiane molte insieme

Fai clic sull'icona **Seleziona persone** sopra l'elenco e spunta le persone, oppure spunta tutte quelle dell'elenco. Prima puoi impostare un filtro per agire su un gruppo, come le persone di un responsabile. Poi fai clic su **Metti in pausa**, **Riprendi** o **Interrompi**.

**Riprendi** può aspettare un giorno che scegli in **Continua il**.

## Rispondi a una domanda su una risposta

Una risposta nella stessa conversazione termina l'esecuzione da sola. Quando Relaticle non è sicuro, mette in pausa l'esecuzione e chiede al suo responsabile. Per esempio, Maya scrive una nuova email invece di rispondere, e Relaticle chiede "Riguarda la sequenza?"

- **Sì. Termina l’esecuzione** la conta come risposta. Solo il responsabile dell'esecuzione può dire di sì.
- **No. Continua** riprende dal passaggio in cui si era fermata.

Se nessuno risponde a questa domanda entro {{ fact:sequences.listen_days }} giorni, l'esecuzione termina.

Una risposta automatica come "I'm out of office until 12 January" mette in pausa l'esecuzione fino al giorno dopo quella data. Relaticle legge la data solo nelle risposte in inglese. Per le altre lingue chiede a te.

## Quando un'esecuzione ha bisogno di te

Un'esecuzione aspetta il suo responsabile anche quando un'email va approvata o un passaggio non è riuscito. Il responsabile riceve una notifica in **Notifiche**, e **Verifica** apre l'esecuzione. La notifica scompare quando non c'è più nulla da decidere. Il filtro **Serve una decisione** in **Destinatari** elenca tutte le esecuzioni in attesa.

Se l'IA non è riuscita a scrivere [la sua parte di un'email](/it/help/sequences/create-a-sequence#fai-scrivere-allia-una-parte-dellemail), il passaggio resta bloccato e non viene inviato nulla. Aggiungi al record quello che manca oppure, se i crediti IA sono finiti, aspetta quelli nuovi. Se è il servizio di IA a non funzionare, Relaticle prova tre volte in pochi minuti prima di bloccare il passaggio. Poi il responsabile fa clic su **Verifica di nuovo**. **Salta passaggio** prosegue senza l'email, a meno che il passaggio non sia **Obbligatorio**.

## Quando un'esecuzione termina da sola

Un'esecuzione termina dopo l'ultimo passaggio, o prima quando non c'è più nulla da seguire. Apri **Impostazioni** e guarda in **Uscite**.

- **Il destinatario risponde** è sempre attivo. Una risposta del destinatario termina l'esecuzione. Una risposta di un'altra persona nella conversazione no.
- **Riunione fissata** termina l'esecuzione quando una nuova riunione con la persona è confermata nel calendario del responsabile.
- **Fase dell’opportunità** la termina quando l'opportunità raggiunge una fase che scegli tu. Una fase impostata dalla sequenza stessa non termina la sua esecuzione.

Una risposta che arriva fino a {{ fact:sequences.listen_days }} giorni dopo l'ultimo passaggio conta ancora. Il responsabile riceve un avviso in **Notifiche** per ogni risposta.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Risposte, riunioni ed email inviate | Richiedono una casella [Google](/it/help/email-and-calendar/connect-your-google-account) o [Microsoft](/it/help/email-and-calendar/connect-your-microsoft-account) collegata. Contano solo le email successive al collegamento |
| Email inviata | Chiude il passaggio da fare quando va all'indirizzo dell'esecuzione, dalla casella del responsabile dell'esecuzione o della persona che ha l'attività. Relaticle non controlla il testo, quindi conta qualsiasi email a quell'indirizzo |
| Due sequenze per un indirizzo | Relaticle collega l'email inviata a entrambe e non chiude nessun passaggio. Fai clic su **Registra email inviata** in quella giusta |
