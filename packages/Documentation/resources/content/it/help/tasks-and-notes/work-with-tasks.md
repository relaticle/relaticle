---
title: Crea e assegna un'attività
description: Un'attività contiene un prossimo passo e può avere stato, priorità, scadenza e assegnatari. Fai clic su Nuovo in Attività o nel tab Attività di un record.
order: 1
updated: "2026-12-25"
related: [help/tasks-and-notes/use-the-task-board, help/tasks-and-notes/take-notes-on-your-records, help/records/restore-deleted-records]
source: 2e77cbf16e09
---

Fai clic su **Nuovo** in **Attività** o nel tab **Attività** di un record, inserisci un **Titolo**, scegli uno o più **Assegnatari** e fai clic su **Salva**. Ogni membro che aggiungi riceve una notifica nell'app, a meno che non l'abbia disattivata o non si sia aggiunto da solo.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Fai clic su **Attività** nella barra laterale, poi su **Nuovo**. Sulla pagina di un record, apri il suo tab **Attività** e fai clic lì su **Nuovo**.
2. Inserisci un **Titolo**. È l'unico campo obbligatorio.
3. Imposta **Stato**, **Priorità** e **Scadenza** se l'attività ne ha bisogno.
4. In **Assegnatari**, scegli uno o più membri. In **Relazioni**, collega le aziende, le persone e le opportunità a cui si riferisce l'attività.
5. Scrivi i dettagli in **Descrizione**. Digita `/` per aggiungere un titolo, un elenco, una checklist o un'immagine.
6. Fai clic su **Salva**, oppure su **Salva & crea un altro** per aggiungere subito la successiva.
::::

## I campi

| Campo | Cosa contiene |
|---|---|
| **Titolo** | Cosa c'è da fare. L'unico campo obbligatorio |
| **Stato** | All'inizio Da fare, In corso o Completata. Per impostazione predefinita sono le colonne della bacheca |
| **Priorità** | All'inizio Bassa, Media o Alta |
| **Scadenza** | Una data e un'ora. Determina il badge di ritardo, l'ordine in **Home** e il riepilogo giornaliero |
| **Assegnatari** | Qualsiasi numero di membri di questo spazio di lavoro |
| **Relazioni** | Le aziende, le persone e le opportunità a cui si riferisce l'attività |
| **Descrizione** | Testo formattato, con checklist e immagini |

Ogni attributo personalizzato che il tuo spazio di lavoro aggiunge alle attività compare sotto questi.

## Modifica, completa o elimina un'attività

Fai clic sul titolo di un'attività nell'elenco per aprirla, cambia quello che ti serve e fai clic su **Salva**. Per completarla, imposta **Stato** su **Completata**, trascina la sua scheda in **Completata** sulla [bacheca delle attività](/it/help/tasks-and-notes/use-the-task-board), oppure fai clic su **Segna come completata** accanto all'attività in **Home**. Per eliminare delle attività, selezionale nell'elenco e scegli **Altro**, **Elimina selezionati**, oppure fai clic su **Elimina** nel menu **Azioni** di una scheda sulla bacheca. Un'attività eliminata si può [ripristinare](/it/help/records/restore-deleted-records).

## Trova le tue attività

- **Home** ha un riquadro **Attività** con fino a {{ fact:tasks.home_max_items }} delle tue attività aperte, quelle con la scadenza più vicina in cima. **Vedi tutte** apre l'elenco filtrato sulle attività assegnate a te.
- In **Attività**, fai clic su **Filtra**, scegli **Assegnatari** e **è tra**, poi scegli un membro. **Raggruppa** riunisce le righe per **Stato** o **Priorità**.
- **Ricerca globale** nella barra laterale trova un'attività dal suo titolo. Il tab **Attività** di un record ha un proprio **Cerca**.

## Notifiche

Apri **Impostazioni** dal menu del tuo avatar, poi **Notifiche**.

- **Attività assegnate** ti avvisa quando qualcun altro ti aggiunge a un'attività. La colonna **App** è attiva all'inizio, mentre **Email** resta disattivata finché non la attivi.
- **Riepilogo giornaliero** ti invia un'email verso le {{ fact:tasks.digest_hour }} nel tuo fuso orario, con le tue attività aperte in ritardo o in scadenza oggi. All'inizio è attivo: disattiva **Attiva il riepilogo giornaliero** per interromperlo. Ogni spazio di lavoro invia il proprio, e solo quando ha qualcosa da elencare.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Titolo | Obbligatorio |
| **Stato** e **Priorità** | Attributi di sistema: puoi rinominare e aggiungere le loro opzioni in **Attributi personalizzati**, ma non eliminarli né cambiarne il tipo |
| **Completata** | Uno stato segna un'attività come completata perché si trova nella sezione **Completato** di **Stato**, quindi puoi rinominare Completata liberamente. **Home** e il riepilogo giornaliero trattano come finite le attività in **Completato** e **Annullato**. **Stato** mantiene almeno uno stato completato: la bacheca, la pagina delle impostazioni e Rela, l'assistente IA integrato, rifiutano di eliminare l'ultimo o di spostarlo fuori da **Completato** |
| Attività di una [sequenza](/it/help/sequences/work-through-the-steps) | Segnarne una come completata registra il suo passaggio. Quando la sequenza termina o prosegue senza di essa, l'attività esce dai tuoi elenchi. Non viene eliminata |
| Immagini in **Descrizione** | PNG, JPEG, GIF o WebP, fino a {{ fact:editor.max_image_size }} ciascuna |
| Riquadro in **Home** | Mostra fino a {{ fact:tasks.home_max_items }} attività. **Vedi tutte** elenca le altre |
| Avviso di assegnazione | Lo ricevono solo i membri appena aggiunti a un'attività, e solo se per loro **Attività assegnate** è attivo. Nessuno riceve un avviso quando una scadenza si avvicina, tranne tramite il riepilogo |
| Riepilogo giornaliero | Inviato solo ai membri che hanno effettuato l'accesso negli ultimi {{ fact:tasks.digest_active_days }} giorni |
| Collegamenti | Un'attività si collega ad aziende, persone e opportunità. Non esistono sottoattività né attività ricorrenti |
| Ricerca nell'elenco | L'elenco **Attività** non ha una casella di ricerca. Usa **Ricerca globale** o **Filtra** |
