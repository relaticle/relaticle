---
title: Usa la bacheca delle attività
description: La bacheca mostra una scheda per attività e, all'inizio, una colonna per Stato. Trascina una scheda in un'altra colonna, o usa Sposta in, e lo stato cambia.
order: 2
updated: "2026-12-11"
related: [help/tasks-and-notes/work-with-tasks, help/custom-attributes/edit-the-options-in-a-select-field, help/records/restore-deleted-records]
source: 73154267c8e5
---

La bacheca delle attività parte con una colonna per ogni **Stato**, e trascinare una scheda in un'altra colonna cambia lo stato dell'attività. Per aprirla, fai clic su **Attività** nella barra laterale e scegli **Bacheca** nel selettore delle viste.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Fai clic su **Attività** nella barra laterale, apri il selettore delle viste, che mostra **Tutte le attività**, e scegli **Bacheca**.
2. Trascina una scheda in un'altra colonna. Oppure fai clic sul pulsante **Azioni** della scheda (tre puntini), poi su **Sposta in** e su uno stato. La modifica si salva subito.
3. Per aggiungere un'attività in uno stato, fai clic sul pulsante più, **Aggiungi attività**, in quella colonna. **Nuovo** nell'intestazione parte dalla prima colonna visibile.
4. Per vedere chi si occupa di cosa, fai clic su **Impostazioni della vista**, poi su **Corsie**, e scegli **Assegnatario**.
::::

![La bacheca delle attività con le colonne To do, In progress e Done, schede con bandierine di priorità, badge di scadenza e avatar degli assegnatari](/help-assets/tasks-and-notes/use-the-task-board-1.png)

## Leggi una scheda

Una scheda mostra il titolo dell'attività, l'inizio della sua descrizione, l'avanzamento della checklist, un badge a bandierina per la **Priorità**, un badge per la **Scadenza** e gli avatar degli assegnatari. Il badge della data indica "Scade oggi" o "Scade domani", mostra una data più lontana così com'è e aggiunge "(scaduta)" a una data passata. Scegli cosa mostrano le schede in **Attributi visibili** nelle **Impostazioni della vista**.

Il menu **Azioni** di una scheda contiene **Copia l'URL dell'attività**, **Copia l'ID dell'attività**, **Modifica**, **Sposta in** ed **Elimina**. Fai clic sulla scheda stessa per modificarla.

## Corsie per assegnatario

Con **Corsie** impostato su **Assegnatario**, ogni membro che ha un'attività sulla bacheca riceve una riga di colonne, e le attività senza nessuno assegnato stanno in **Senza assegnatario**. Trascina una scheda nella corsia di un altro membro per passargliela. Quel membro sostituisce quello della corsia da cui la scheda è uscita, e chiunque altro sia assegnato all'attività resta.

## Organizza la bacheca per te

Fai clic su **Filtra** per restringere la bacheca, ad esempio agli **Assegnatari** di un solo membro. Fai clic su **Ordina** per ordinare le schede in ogni colonna. Senza un ordinamento, le schede mantengono l'ordine in cui le hai trascinate.

Trascina l'intestazione di una colonna a sinistra o a destra per spostare quello stato. Puoi anche riordinare gli stati in **Colonne visibili** nelle **Impostazioni della vista**, dove funzionano anche **Sposta su** e **Sposta giù**. Lì puoi disattivare uno stato per nasconderne la colonna, o attivare **Senza Stato** per le attività che non ne hanno uno. I pulsanti alla fine della riga dei filtri sono **Colonne compresse**, **Colonne espanse**, **Schede compatte** e **Schede complete**.

Questo layout, i tuoi filtri, l'ordinamento e le corsie vengono salvati solo per te. Scegli **Crea nuova vista** nel selettore delle viste per conservarlo come una vista che vedi solo tu.

**Raggruppato per** nelle **Impostazioni della vista** può invece costruire le colonne da un altro attributo a scelta, come **Priorità**. Trascinare una scheda cambia allora quell'attributo. Il resto di questa pagina presuppone che la bacheca sia raggruppata per **Stato**.

## Modifica gli stati

Le colonne sono le opzioni dell'attributo **Stato** delle attività: all'inizio Da fare, In corso e Completata. Fai clic su **Aggiungi stato** alla fine della bacheca per aggiungerne uno. Fai clic sull'intestazione di una colonna per rinominarla, cambiarne il colore, nasconderla o comprimerla, oppure fai clic su **Elimina stato**. **Coriandoli** in quel menu lancia coriandoli sullo schermo di chiunque sposti una scheda in quello stato, per tutti nello spazio di lavoro. Puoi anche [modificare le opzioni in Attributi personalizzati](/it/help/custom-attributes/edit-the-options-in-a-select-field).

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Modificare gli stati | {{ fact:roles.can.fields.manage }} Vale per aggiungere, rinominare, eliminare, colorare e per **Coriandoli** |
| **Completata** | Puoi rinominarla. Finché è l'unico stato nella sezione **Completato** di **Stato**, il suo menu non ha **Elimina stato**, perché un'attività ha bisogno di uno stato che la segni come completata |
| Riordinare a mano | Non con un ordinamento attivo. Trascinare all'interno di una colonna mostra "Le schede sono ordinate per" e il campo. Rimuovi prima l'ordinamento |
| Corsie | **Nessuna corsia** o **Assegnatario**. Un'attività con due assegnatari compare in entrambe le corsie |
| Colonne lunghe | Le schede si caricano a blocchi. Scorri una colonna verso il basso per caricare le successive. Con le corsie attive, una colonna di una corsia che contiene altre schede termina con **Mostra** e il numero rimanente, ad esempio "Mostra 3 in più" |
| Il tuo layout | Ordine delle colonne, colonne nascoste, filtri, ordinamento e corsie valgono solo per te. L'ordine proprio dell'attributo **Stato** è il punto di partenza di ogni membro |
| Eliminare una scheda | Sposta l'attività in **Record eliminati**. Vedi [Ripristina un record eliminato](/it/help/records/restore-deleted-records) |
