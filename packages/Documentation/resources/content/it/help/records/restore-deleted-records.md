---
title: Ripristinare un record eliminato
description: Un record eliminato resta in Record eliminati finché qualcuno non lo elimina definitivamente. Filtra l'elenco, selezionalo e clicca Ripristina selezionati.
order: 4
updated: "2026-12-04"
related: [help/records/company-records, help/records/export-your-data, help/records/see-who-changed-a-record]
source: cc0eb4acff9b
---

Un'azienda, una persona, un'opportunità, un'attività o una nota eliminata conserva i suoi valori e collegamenti in **Record eliminati** finché qualcuno non la elimina definitivamente. Apri il suo elenco, aggiungi il filtro **Record eliminati** impostato su **solo questi**, seleziona il record e fai clic su **Ripristina selezionati**.

:::who
{{ fact:roles.can.records.delete }}
:::

::::steps
1. Apri l'elenco del tipo di record nella barra laterale, ad esempio **Aziende**. In **Opportunità** scegli **Tutte le opportunità** nel selettore delle viste, e in **Note** scegli **Tutte le note**, perché la bacheca e le schede non hanno caselle di selezione.
2. Fai clic su **Filtra** e scegli **Record eliminati**, l'ultimo campo dell'elenco. Poi scegli **solo questi**. Ora l'elenco mostra solo i record eliminati.
3. Seleziona il record, o più di uno.
4. Fai clic su **Ripristina selezionati** nella barra in fondo all'elenco, poi su **Ripristina**.
::::

Il record torna nel suo elenco con i suoi valori e collegamenti: le persone e le opportunità di un'azienda, e le attività e le note collegate. La sua scheda **Cronologia** conserva la cronologia degli ultimi {{ fact:activity.retention_days }} giorni. Per tornare all'elenco normale, fai clic su **Rimuovi il filtro dei record eliminati** sul chip del filtro.

## Eliminare un record

Nella pagina di un record, fai clic sul pulsante **Azioni** (tre puntini), poi su **Elimina record** ed **Elimina**. In un elenco, seleziona le righe e scegli **Altro**, **Elimina selezionati**. In entrambi i casi il record esce da elenchi, ricerca e bacheca e passa in **Record eliminati**.

## Eliminare un record definitivamente

Con **solo questi** impostato, seleziona il record, poi scegli **Altro**, **Elimina forzatamente selezionati** ed **Elimina**. Così il record viene rimosso per sempre e non c'è modo di ripristinarlo in Relaticle. {{ fact:roles.can.records.force_delete }} Se hai dubbi, prima [esporta i record](/it/help/records/export-your-data).

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Per quanto restano i record eliminati | Finché qualcuno non li elimina definitivamente. Non scadono da soli |
| Eliminare l'intero spazio di lavoro | Rimuove ogni record, eliminato o no, {{ fact:deletion.grace_days }} giorni dopo che il proprietario ha eliminato lo spazio di lavoro |
| Domini ed email presi nel frattempo | I domini di un'azienda eliminata e le email di una persona eliminata sono liberi per altri record. Se un altro record ne ha preso uno, il ripristino si ferma con "1 record non è stato ripristinato" e indica il valore e chi lo ha. Modifica prima quel record |
| Record collegati | Eliminare un'azienda lascia al loro posto le sue persone, opportunità, attività e note. Ripristinare l'azienda le collega di nuovo |
| Eliminazione definitiva | Permanente. Nessun elenco, filtro o ripristino riporta indietro il record |
| Cronologia | La **Cronologia** dello spazio di lavoro conserva chi ha eliminato e ripristinato un record per {{ fact:activity.retention_days }} giorni, anche dopo un'eliminazione definitiva. Vedi [Vedere chi ha modificato un record](/it/help/records/see-who-changed-a-record) |
