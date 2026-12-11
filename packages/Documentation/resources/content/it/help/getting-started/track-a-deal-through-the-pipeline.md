---
title: Segui un'opportunità nella pipeline
description: Un'opportunità è una vendita in corso. Creala con Nuovo, poi trascina la sua scheda sulla bacheca Pipeline man mano che la vendita avanza.
order: 3
updated: "2026-12-04"
related: [help/getting-started/add-your-first-person, help/records/opportunity-records, help/custom-attributes/edit-the-options-in-a-select-field]
source: e61d1c2c04d8
---

Un'opportunità è una vendita in corso, mostrata come scheda nella colonna della sua fase sulla bacheca **Pipeline** in **Opportunità**. Quando la vendita avanza, trascina la scheda nella colonna successiva: la nuova fase si salva appena la rilasci.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Fai clic su **Opportunità** nella barra laterale. La pagina si apre su **Pipeline**, la bacheca.
2. Fai clic su **Nuovo**.
3. Scrivi un nome in **Nome**. Scegli un'**Azienda** e un **Referente**, e compila **Importo** e **Data di chiusura** se li conosci. **Fase** parte dalla prima fase.
4. Fai clic su **Salva**. La scheda compare nella colonna della sua fase.
5. Quando la vendita va avanti, trascina la scheda nella colonna successiva. Ogni colonna mostra quante schede contiene.
::::

![La bacheca Pipeline con le opportunità di Airbnb, Stripe, Notion, Linear, Apple e Vercel nelle colonne Prospecting, Qualification e Needs Analysis](/help-assets/getting-started/track-a-deal-through-the-pipeline-1.png)

## Cambia la fase dal record

Apri l'opportunità, fai clic su **Modifica**, scegli una nuova **Fase** e fai clic su **Salva**. La **Cronologia** del record mostra chi ha cambiato la fase e quando, ovunque sia avvenuta la modifica.

## Organizza la bacheca

Fai clic su **Impostazioni della vista** in cima alla bacheca. In **Colonne visibili**, disattiva una fase per nasconderne la colonna, oppure attiva **Senza Fase** per aggiungere una colonna con le opportunità senza fase. **Raggruppato per** costruisce le colonne da un altro attributo a scelta singola invece che da **Fase**.

## Rinomina o aggiungi fasi

**Fase** è un attributo di selezione, quindi le sue opzioni sono le fasi. Fai clic sul nome del tuo spazio di lavoro in cima alla barra laterale, poi su **Impostazioni dello spazio di lavoro**, **Attributi personalizzati** e **opportunità**, e scegli **Modifica** nel menu della riga **Fase**. Lì puoi rinominare, ricolorare, riordinare o aggiungere le fasi, come spiega [Modifica le opzioni di un attributo di selezione](/it/help/custom-attributes/edit-the-options-in-a-select-field).

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Obbligatorio | Solo **Nome** |
| Fasi iniziali | Prospezione, Qualificazione, Analisi delle esigenze, Proposta di valore, Identificazione dei decisori, Analisi della percezione, Proposta/Preventivo, Negoziazione/Revisione, Chiusa vinta e Chiusa persa. Uno spazio di lavoro configurato per customer success, selezione del personale, raccolta fondi o investimenti parte invece con fasi adatte a quel lavoro |
| Fase | Una sola fase per opportunità |
| Eliminare **Fase** | **Fase** è un attributo di **Sistema**, quindi puoi modificarlo ma non eliminarlo |
