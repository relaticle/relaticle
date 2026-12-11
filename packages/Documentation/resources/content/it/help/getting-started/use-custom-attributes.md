---
title: Usa gli attributi personalizzati
description: Un attributo personalizzato aggiunge un valore che Relaticle non prevede, come la fonte del lead. Aggiungilo in Impostazioni dello spazio di lavoro.
order: 5
updated: "2026-12-06"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: 37f90361282a
---

Un attributo personalizzato aggiunge un valore per cui Relaticle non ha un posto predefinito, come la fonte del lead, e compare nei moduli di quel tipo di record appena lo salvi. Apri **Impostazioni dello spazio di lavoro**, **Attributi personalizzati**, scegli il tipo di record, fai clic su **Aggiungi attributo**, scegli un **Tipo**, inserisci un **Nome** e fai clic su **Salva**.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Fai clic sul nome del tuo spazio di lavoro in cima alla barra laterale, poi su **Impostazioni dello spazio di lavoro** e sulla scheda **Attributi personalizzati**.
2. Scegli il tipo di record a sinistra: **Aziende**, **Persone**, **Opportunità**, **Attività** o **Note**.
3. Fai clic su **Aggiungi attributo**.
4. Scegli un **Tipo**, come Testo, Numero, Valuta, Data, Menu a tendina o Link, e scrivi un **Nome**.
5. Per Menu a tendina e gli altri tipi a scelta, fai clic su **Aggiungi opzione** una volta per ogni scelta e dalle un nome.
6. Fai clic su **Salva**.
::::

![La scheda Custom attributes per le opportunità, con Amount, Close Date e Stage contrassegnati come System, e un attributo Lead Source di tipo Select](/help-assets/getting-started/use-custom-attributes-1.png)

L'attributo compare subito nei moduli, nelle pagine dei record e negli elenchi di quel tipo di record.

![Il modulo Create Opportunity con il nuovo attributo Lead Source subito sotto Stage](/help-assets/getting-started/use-custom-attributes-2.png)

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Nomi | Fino a {{ fact:attributes.max_name_length }} caratteri, unici all'interno di un tipo di record. Un nome già in uso viene rifiutato, anche se cambiano maiuscole e minuscole |
| Tipi a scelta | Richiedono almeno un'opzione, altrimenti **Salva** non li salva |
| Filtri | Ogni attributo si può filtrare, tranne gli attributi Area di testo, Editor di testo formattato e Selettore colore, quelli crittografati più vecchi e quelli disattivati |
| Rimozione | Prima disattiva l'attributo. **Elimina** compare solo dopo la disattivazione e rimuove ogni valore salvato. Vedi [Aggiungi, modifica, disattiva ed elimina attributi](/it/help/custom-attributes/add-and-manage-fields) |
| Impostazioni | Ogni tipo ha le sue. [Controlla dove compare un attributo](/it/help/custom-attributes/control-where-a-field-appears) le elenca |
| Attributi di sistema | Non si possono rimuovere. [Aggiungi, modifica, disattiva ed elimina attributi](/it/help/custom-attributes/add-and-manage-fields#attributi-di-sistema) li elenca |
| Tipi | [Tipi di attributo che puoi aggiungere](/it/help/custom-attributes/field-types-you-can-add) li elenca tutti |
