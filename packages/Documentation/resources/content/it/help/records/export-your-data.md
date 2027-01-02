---
title: Esportare i record in CSV o Excel
description: Esporta aziende, persone, opportunità, attività o note dal loro elenco. Il file segue i tuoi filtri e arriva in CSV ed Excel tra le tue notifiche.
order: 5
updated: "2026-12-25"
related: [help/import/update-existing-records, help/import/prepare-your-csv, help/records/restore-deleted-records]
source: 7a297c25e3b4
---

Un'esportazione scarica i record di un elenco come file CSV e come file Excel, con le colonne che scegli e solo i record che mostrano i tuoi filtri. Apri l'elenco, fai clic su **Importa / Esporta** e sull'esportazione di quell'elenco, ad esempio **Esporta aziende**, poi fai clic su **Esporta** e scarica il file dalle tue notifiche quando è pronto.

:::who
{{ fact:roles.can.data.export }}
:::

::::steps
1. Apri l'elenco nella barra laterale: **Aziende**, **Persone**, **Opportunità**, **Attività** o **Note**. Aggiungi prima un filtro con **Filtra** se vuoi solo alcuni record.
2. Fai clic su **Importa / Esporta**, poi su **Esporta aziende** (oppure **Esporta persone**, **Esporta opportunità**, **Esporta attività**, **Esporta note**).
3. In **Colonne**, disattiva le colonne che non vuoi o rinominane l'intestazione. **Deseleziona tutte** disattiva tutte le colonne.
4. Fai clic su **Esporta**. Un avviso indica quante righe conterrà l'esportazione.
5. Al termine, il pulsante delle notifiche accanto alla casella di ricerca contiene **Esportazione completata** con due link. Fai clic su **Scarica .csv** o **Scarica .xlsx**.
::::

Per esportare solo alcuni record, seleziona le loro righe nell'elenco (in **Opportunità** scegli prima **Tutte le opportunità** nel selettore delle viste, e in **Note** scegli **Tutte le note**) e fai clic su **Esporta aziende** (o sull'esportazione di quell'elenco) nella barra che compare in basso.

Le persone di una sequenza di follow-up hanno un'esportazione dedicata. Consulta [Vedi i risultati di una sequenza](/it/help/sequences/see-the-results-of-a-sequence#esporta-lelenco).

## Cosa contiene il file

Un'esportazione contiene le colonne qui sotto, in quest'ordine, poi una colonna per ogni attributo personalizzato. Tieni **ID** quando il file è il punto di partenza per [aggiornare i record con un'importazione](/it/help/import/update-existing-records). Date e orari sono nel tuo fuso orario, indicato nell'intestazione, come in "Creato il (Europe/Rome)".

| Tipo di record | Colonne |
|---|---|
| Aziende | ID, Nome azienda, Spazio di lavoro, Responsabile, Creato da, Numero di persone, Numero di opportunità, Creato il, Aggiornato il, Origine della creazione |
| Persone | ID, Spazio di lavoro, Creato da, Origine della creazione, Azienda, Nome, Creato il, Aggiornato il, Eliminato il |
| Opportunità | ID, Nome opportunità, Azienda, Referente, Spazio di lavoro, Creato da, Numero di note, Numero di attività, Creato il, Aggiornato il, Origine della creazione |
| Attività | ID, Spazio di lavoro, Creato da, Origine della creazione, Qualifica, Creato il, Aggiornato il |
| Note | ID, Spazio di lavoro, Creato da, Origine della creazione, Qualifica, Creato il, Aggiornato il, Eliminato il |

Nella bacheca **Pipeline** e nella bacheca delle attività, l'esportazione contiene ogni record che corrisponde ai filtri, compresi quelli nelle colonne nascoste e quelli senza fase o stato.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Chi può scaricare | Solo chi ha avviato l'esportazione, finché è ancora membro del suo spazio di lavoro |
| Un elenco per esportazione | Ogni esportazione contiene un solo tipo di record. Esporta ogni elenco per averli tutti |
| Record eliminati | Inclusi solo quando il filtro **Record eliminati** dell'elenco li include |
| Cronologia | La cronologia delle modifiche non fa parte di nessuna esportazione |
| Ritorno in Relaticle | Un'esportazione non è un backup che si ripristina da solo. Riporta i record con un'[importazione](/it/help/import/update-existing-records) |
