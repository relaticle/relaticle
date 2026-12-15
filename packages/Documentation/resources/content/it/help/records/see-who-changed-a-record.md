---
title: Vedere chi ha modificato un record
description: La scheda Cronologia di un'azienda, persona o opportunità mostra chi ha cambiato cosa e quando. Proprietari e amministratori vedono tutti i record.
order: 6
updated: "2026-12-04"
related: [help/records/company-records, help/records/restore-deleted-records, help/records/export-your-data]
source: 54d3cccee705
---

Apri l'azienda, la persona o l'opportunità e fai clic sulla sua scheda **Cronologia**, che elenca chi l'ha creata e modificata e quando negli ultimi {{ fact:activity.retention_days }} giorni, con il valore vecchio e nuovo di ogni attributo. Proprietari e amministratori possono cercare in tutti i record insieme, attività e note comprese, in **Impostazioni dello spazio di lavoro**, **Cronologia**.

::::steps
1. Apri il record da **Aziende**, **Persone** o **Opportunità**.
2. Fai clic sulla scheda **Cronologia**, oppure su **Vedi tutto** accanto a **Cronologia** in **Panoramica**.
3. Trova la voce, ad esempio "Pedro Pro ha modificato 2 attributi", e fai clic per vedere il valore vecchio e nuovo di ogni attributo.
::::

La scheda mostra anche le note e le attività aggiunte al record. Compaiono le modifiche di ogni membro, fatte nell'app, con un'importazione, tramite l'API, tramite il server MCP o da Rela, l'assistente AI integrato.

## Tutto lo spazio di lavoro insieme

:::who
{{ fact:roles.can.activity.view }}
:::

Fai clic sul nome del tuo spazio di lavoro in cima alla barra laterale, poi su **Impostazioni dello spazio di lavoro** e **Cronologia**. Ogni riga mostra **Quando**, **Chi**, **Origine**, **Azione**, **Tipo**, **Record** e **Modifiche**, e **Visualizza tutte le modifiche** apre l'elenco completo di un salvataggio.

- **Cerca per nome del record** trova le righe di un record dal suo nome.
- **Filtra** restringe il registro per **Azione** (Creazione, Modifica, Eliminazione, Ripristino, Importazione, Importazione non riuscita), **Tipo**, **Chi**, **Origine** e un intervallo di date con **Dal** e **Al**.

Dopo un'eliminazione definitiva la pagina del record non c'è più, ma le sue righe restano qui con il nome che aveva, quindi puoi ancora vedere chi l'ha eliminato. Le importazioni compaiono come una riga ciascuna, con quanti record hanno creato, aggiornato o non sono riuscite a importare.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Per quanto viene conservata la cronologia | {{ fact:activity.retention_days }} giorni. Le voci più vecchie vengono rimosse ogni giorno |
| Attività e note | Nessuna scheda **Cronologia** propria. Le loro modifiche compaiono in **Impostazioni dello spazio di lavoro**, **Cronologia** |
| Membri e visualizzatori | Vedono la scheda **Cronologia** di un record, ma non il registro dello spazio di lavoro |
| Annullare | Il registro mostra una modifica ma non può annullarla. Riporta il record al valore precedente, oppure [ripristinalo](/it/help/records/restore-deleted-records) se è stato eliminato |
| Esportazione | La cronologia non fa parte di un'[esportazione](/it/help/records/export-your-data) |
