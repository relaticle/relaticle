---
title: Scegli dove compare un attributo
description: Ogni attributo attivo compare in moduli, pagine dei record, elenchi, esportazioni e Rela. Le impostazioni della vista scelgono le colonne di un elenco.
order: 3
updated: "2026-12-06"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: 87474a958c4c
---

Un attributo attivo compare ovunque compaia il suo tipo di record: i moduli di creazione e modifica, la pagina del record, l'elenco, le esportazioni e Rela, l'assistente IA integrato. Nessuna impostazione dell'attributo lo nasconde in uno di questi posti.

Per nascondere una colonna, usa le **Impostazioni della vista** dell'elenco. Per togliere un attributo da tutti i posti, scegli **Disattiva** in **Impostazioni dello spazio di lavoro**, **Attributi personalizzati**: i suoi valori vengono conservati.

## Scegli le colonne di un elenco

::::steps
1. Apri l'elenco, ad esempio **Aziende**.
2. Fai clic su **Impostazioni della vista** sopra l'elenco.
3. Trascina una colonna per spostarla, oppure apri il suo menu e scegli **Nascondi dalla vista**.
4. Scegli **Aggiungi attributo alla vista** per riportare come colonna un attributo nascosto.
::::

Finché non la cambi, un elenco mostra una colonna per ogni attributo attivo. Le tue scelte di colonne valgono solo per te, e una vista salvata aperta le conserva. Nascondere una colonna cambia solo l'elenco: il modulo e la pagina del record mostrano ancora l'attributo.

## Impostazioni per tipo

:::who
{{ fact:roles.can.fields.manage }}
:::

Il modulo dell'attributo in **Attributi personalizzati** mostra solo le impostazioni che il suo tipo supporta.

| Impostazione | Disponibile per | Cosa fa |
|---|---|---|
| Attiva i colori delle opzioni | Menu a tendina, Selezione multipla, Inserimento tag | Dà a ogni opzione un colore, mostrato sui suoi badge e, per un Menu a tendina, sulle colonne della bacheca |
| Consenti più valori | Email, Numero di telefono, Link, Record | Permette a un record di avere più valori |
| Numero massimo di valori | Email, Numero di telefono, Link | Limita i valori di un record, fino a 20. Compare quando **Consenti più valori** è attivo |
| Univoco per tipo di entità | Testo, Area di testo, Numero, Email, Numero di telefono, Link | Rifiuta un valore che un altro record dello stesso tipo ha già, con un messaggio come `Il valore "DE811569869" è già assegnato a un altro record.` |

La colonna **Disponibile per** elenca i tipi che puoi aggiungere. Anche l'attributo predefinito **Domini** sulle aziende consente più valori, e il suo **Univoco per tipo di entità** è attivo e bloccato, così due aziende non condividono mai un dominio.

## Filtri e ordinamento

Filtrare e ordinare non richiedono impostazioni. Un elenco si può filtrare per qualsiasi attributo tranne quelli di tipo Area di testo, Editor di testo formattato e Selettore colore, quelli cifrati in passato e quelli disattivati. Si può ordinare per gli stessi attributi, tranne quelli di tipo Email, Numero di telefono, Link, Selezione multipla, Elenco di caselle di controllo, Inserimento tag e Record e tranne **Domini**. [Trova tutto con ricerca e filtri](/it/help/getting-started/find-anything-with-search-and-filters) spiega come.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Ambito | Le scelte di colonne in **Impostazioni della vista** valgono solo per te. L'attributo stesso compare per tutti nello spazio di lavoro |
| Nascondere in un solo posto | Non è possibile. Disattiva l'attributo per toglierlo da moduli, pagine dei record, elenchi, esportazioni e Rela |
| Attributi obbligatori | Nessun attributo si può rendere obbligatorio, quindi un record si salva sempre con i suoi attributi vuoti |
| Cifratura | I nuovi attributi non vengono mai cifrati. Uno cifrato in passato resta cifrato e non si può filtrare né ordinare |
