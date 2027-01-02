---
title: Prendi note sui tuoi record
description: Una nota conserva verbali o contesto in testo formattato, collegata ad aziende, persone e opportunità. Aggiungila da Note o dal tab Note di un record.
order: 3
updated: "2026-12-26"
related: [help/tasks-and-notes/work-with-tasks, help/records/company-records, help/records/restore-deleted-records]
source: e895c42a7f0b
---

Per prendere una nota su un'azienda, una persona o un'opportunità, apri il suo tab **Note** e fai clic su **Nuovo**. Inserisci un **Titolo** di massimo {{ fact:notes.max_title_length }} caratteri, scrivi in **Testo** e fai clic su **Salva** per salvare la nota su quel record.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Apri la pagina del record e fai clic sul suo tab **Note**, poi su **Nuovo**. Oppure fai clic su **Note** nella barra laterale, poi su **Nuovo**, e collega i record in **Relazioni**.
2. Inserisci un **Titolo**.
3. Scrivi in **Testo**. Digita `/` per aggiungere un titolo, un elenco, una tabella o un'immagine.
4. Fai clic su **Salva**, oppure su **Salva & crea un altro** per aggiungere subito la successiva.
::::

## Una nota su più record

Una nota può stare su più record contemporaneamente, ad esempio su un'azienda e sulle due persone presenti alla riunione. Aggiungili in **Relazioni** mentre scrivi la nota, oppure fai clic su **Modifica** in seguito e aggiungine altri.

Nel tab **Note** di un'azienda o di un'opportunità, **Collega** aggiunge una nota già esistente, e **Scollega** nel menu **Azioni** di una riga rimuove solo il collegamento. Il tab **Note** di una persona non ha **Collega** né **Scollega**, quindi modifica invece le **Relazioni** della nota. **Elimina record** è diverso: rimuove la nota da tutti i record su cui si trova.

## Ritrova una nota

- **Note** nella barra laterale si apre su **Schede**, con le più recenti in cima, raggruppate in "Create oggi", "Create questa settimana" e così via. **Cerca** lì trova i titoli delle note, e **Filtra** restringe le schede.
- Scegli **Tutte le note** nel selettore delle viste per una tabella con **Titolo**, **Relazioni**, **Creato da** e **Creato il**.
- Il tab **Note** di ogni record elenca le note collegate, con un proprio **Cerca**.
- **Cerca** nella barra laterale trova una nota dal suo titolo o dal suo testo.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Titolo | Obbligatorio, fino a {{ fact:notes.max_title_length }} caratteri. Uno più lungo viene rifiutato al salvataggio |
| **Testo** | Un attributo di sistema: non puoi eliminarlo né cambiarne il tipo |
| Checklist | Solo la **Descrizione** di un'attività le ha. In una nota usa un elenco puntato |
| Immagini in **Testo** | PNG, JPEG, GIF o WebP, fino a {{ fact:editor.max_image_size }} ciascuna |
| Chi vede una nota | Tutti nello spazio di lavoro che possono vedere i record. Non esistono note private |
| Ricerca | **Cerca** in **Schede** trova solo i titoli. **Cerca** nella barra laterale legge anche il testo in **Testo** |
| Tab di una persona | Niente **Collega** né **Scollega**. Modifica invece le **Relazioni** della nota |
| Eliminazione | Rimuove la nota da tutti i record. Finisce in **Record eliminati**, vedi [Ripristina un record eliminato](/it/help/records/restore-deleted-records) |
