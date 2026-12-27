---
title: Lavorare con i record delle opportunità
description: Un record opportunità contiene una vendita in corso con importo, data di chiusura e fase, collegata a un'azienda e a una persona, in bacheca o in elenco.
order: 3
updated: "2026-12-25"
related: [help/getting-started/track-a-deal-through-the-pipeline, help/custom-attributes/edit-the-options-in-a-select-field, help/records/company-records]
source: 578d6aaad4b7
---

Un record opportunità contiene una vendita in corso: il suo importo, la data di chiusura, la fase, l'azienda con cui la stai trattando e la persona con cui lavori lì. **Opportunità** nella barra laterale apre la bacheca **Pipeline**, dove ogni opportunità è una scheda nella colonna della sua fase e **Apri l'anteprima** sulla scheda mostra l'intero record.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Fai clic su **Opportunità** nella barra laterale. La pagina si apre su **Pipeline**, la bacheca.
2. Passa il mouse su una scheda e fai clic su **Apri l'anteprima** per leggere l'opportunità in un pannello laterale. Lì, **Apri il record** apre la sua pagina completa.
3. Per modificarla, fai clic sulla scheda, cambia **Nome**, **Azienda**, **Referente** o qualsiasi altro campo e fai clic su **Invia**. Nella pagina dell'opportunità, **Modifica** apre gli stessi campi con **Salva**.
4. Per spostarla in un'altra fase dalla bacheca, trascina la scheda in quella colonna, oppure fai clic sul pulsante **Azioni** della scheda e scegli **Sposta in**.
5. Dopo **Sposta in**, scegli la nuova fase. La scheda passa a quella colonna.
::::

## I campi

| Campo | Cosa contiene |
|---|---|
| **Nome** | Di che vendita si tratta. L'unico campo obbligatorio |
| **Azienda** | L'azienda con cui c'è la vendita |
| **Referente** | La persona con cui lavori presso l'azienda |
| **Importo** | Quanto vale la vendita. Le schede lo mostrano per impostazione predefinita |
| **Data di chiusura** | Quando dovrebbe chiudersi. Le schede mostrano "Chiusura oggi", "Chiusura domani" o la data con "(scaduta)" |
| **Fase** | A che punto è nella tua pipeline. Le sue opzioni sono le tue fasi |

Anche ogni attributo personalizzato che il tuo spazio di lavoro aggiunge per le opportunità compare qui.

## La bacheca e l'elenco

Apri il selettore delle viste (**Pipeline**) e scegli **Tutte le opportunità** per avere invece una tabella ordinabile. Nella bacheca, **Filtra** restringe ogni colonna e **Ordina** ordina le schede all'interno di ogni colonna. Senza un ordinamento, le schede mantengono l'ordine in cui le hai trascinate.

**Impostazioni della vista** definisce la bacheca. **Raggruppato per** costruisce le colonne da un altro attributo a scelta singola. **Colonne visibili** nasconde una colonna, e **Mostra Senza Fase** ne aggiunge una per le opportunità senza fase. **Corsie** divide la bacheca in una corsia per azienda. **Attributi visibili** sceglie cosa mostra ogni scheda, e **Aggiungi attributo alla vista** ne aggiunge altri. **Mostra le etichette degli attributi** e **Nascondi gli attributi vuoti** cambiano l'aspetto di una scheda.

I pulsanti alla fine della riga dei filtri passano da **Colonne compresse** a **Colonne espanse**, e da **Schede compatte** a **Schede complete**. Ogni colonna ha **Aggiungi opportunità**, che ne crea una in quella fase. La bacheca salva impostazioni, filtri e ordinamento solo per te. Scegli **Crea nuova vista** nel selettore delle viste per salvare la bacheca come vista.

Il menu nell'intestazione di una fase può rinominarla, cambiarne il colore, nasconderla, comprimerla o eliminarla, e attivare **Coriandoli** per le schede spostate al suo interno. Per modificare le fasi serve il permesso di gestire gli attributi personalizzati. {{ fact:roles.can.fields.manage }}

## La pagina del record

La pagina si apre su **Panoramica**, che mostra la fase su una barra con tutte le fasi, poi **Importo**, **Data di chiusura**, **Azienda**, **Referente** e la prossima attività in scadenza, e le ultime modifiche, note, attività ed email. Seguono le schede **Cronologia**, **Attività** e **Note**, più **Email** e **Riunioni** quando la sincronizzazione di email e calendario è attiva. L'intestazione ha **Modifica** e il pulsante **Azioni** (tre puntini) con **Copia l'URL della pagina**, **Copia l'ID del record** ed **Elimina record**.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Nome | Obbligatorio |
| Fase | Una fase per opportunità |
| Azienda e Referente | Uno per ciascuno |
| Eliminare gli attributi predefiniti | **Importo**, **Data di chiusura** e **Fase** sono attributi **Sistema**: puoi modificarli in **Attributi personalizzati** ma non eliminarli |
| Importo | Una sola valuta, impostata sull'attributo **Importo**, per tutte le opportunità |
