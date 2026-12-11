---
title: Modifica le opzioni di un attributo a scelta
description: Rinomina, riordina, colora, aggiungi o rimuovi le scelte di un menu a tendina, fasi e stati delle attività compresi, dalle impostazioni o dalla bacheca.
order: 4
updated: "2026-12-11"
related: [help/custom-attributes/add-and-manage-fields, help/getting-started/track-a-deal-through-the-pipeline, help/tasks-and-notes/use-the-task-board]
source: 44ff776c2733
---

Scegli **Modifica** nel menu della riga dell'attributo in **Impostazioni dello spazio di lavoro**, **Attributi personalizzati**, cambia le opzioni e fai clic su **Salva modifiche**: moduli, filtri e bacheche usano le nuove opzioni. Rinominare un'opzione la lascia su ogni record che l'aveva, mentre un'opzione rimossa viene tolta dai record che la usavano.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Fai clic sul nome del tuo spazio di lavoro in cima alla barra laterale, poi su **Impostazioni dello spazio di lavoro**, poi sulla scheda **Attributi personalizzati**.
2. Scegli il tipo di record: **Opportunità** per **Fase**, **Attività** per **Stato** e **Priorità**.
3. Scegli **Modifica** nel menu della riga dell'attributo.
4. Scrivi sopra il nome di un'opzione per rinominarla, oppure fai clic su **Aggiungi opzione** per aggiungerne una.
5. Trascina le frecce all'inizio di una riga per riordinare, oppure fai clic sul cestino alla fine per rimuovere l'opzione.
6. Con **Attiva i colori delle opzioni** attivo, scegli il colore di ogni opzione nel riquadro accanto al suo nome.
7. Fai clic su **Salva modifiche**.
::::

![Le opzioni di Stage nel modulo Edit attribute, ogni fase della pipeline con la maniglia per riordinare, il riquadro del colore, il nome e il cestino, e Add option sotto](/help-assets/custom-attributes/edit-the-options-in-a-select-field-1.png)

Le bacheche costruiscono le loro colonne dalle opzioni. Un ordine delle colonne che imposti su una bacheca, e le colonne che nascondi lì, si applicano in aggiunta. Rinominare Prospezione in Nuovo lead cambia il titolo di quella colonna, e una nuova opzione aggiunge una colonna.

## Sezioni di un attributo di stato

**Fase** e lo **Stato** delle attività sono attributi di stato. Le loro opzioni stanno in quattro sezioni: **Non iniziato**, **Iniziato**, **Completato** e **Annullato**. La sezione dice cosa significa un'opzione, qualunque sia il suo nome. Un'attività in **Completato** è finita, e un'opportunità in **Completato** è vinta.

Fai clic su **Aggiungi opzione** sotto una sezione per aggiungere lì un'opzione. Per spostarla, fai clic sulle frecce alla fine della sua riga, scegli la **Sezione** e fai clic su **Sposta**. Un'opzione che non sta ancora in nessuna sezione compare sotto **Senza categoria**, e i suoi record contano come aperti finché non la sposti.

## Modifica le fasi sulla bacheca

Sulla bacheca delle opportunità, fai clic sull'intestazione di una colonna. Rinomina la fase in **Nome della colonna (fase)**, scegli un colore oppure scegli **Elimina fase**. **Aggiungi fase** dopo l'ultima colonna ne aggiunge una. **Comprimi fase** e **Nascondi fase** cambiano la disposizione della bacheca e lasciano invariate le opzioni. La bacheca delle attività offre lo stesso, con lo stato al posto della fase.

Prima dell'eliminazione, la bacheca dice quanti record perderanno la fase, ad esempio "3 opportunità resteranno senza fase." Quei record compaiono nella colonna **Senza Fase** quando è attiva nelle **Impostazioni della vista**.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Nomi delle opzioni | Devono essere diversi all'interno di un attributo, senza distinguere maiuscole e minuscole |
| Almeno un'opzione | Menu a tendina, Selezione multipla, Pulsanti di opzione, Pulsanti di selezione ed Elenco di caselle di controllo ne mantengono una. La bacheca rifiuta di eliminare l'ultima fase, o l'ultima ancora visibile |
| Sezione **Completato** | Un attributo di stato vi mantiene almeno un'opzione. La pagina delle impostazioni, la bacheca e Rela, l'assistente IA integrato, rifiutano di eliminare l'ultima o di spostarla fuori. Rinominarla si può |
| Opzioni per attributo | Fino a {{ fact:attributes.max_options }}, nella pagina delle impostazioni, sulla bacheca e in Rela |
| Rimuovere un'opzione nelle impostazioni | La toglie da ogni record che la usava, senza annullamento. |
| Colori | Solo attributi di tipo Menu a tendina, Selezione multipla e Inserimento tag con **Attiva i colori delle opzioni** attivo |
