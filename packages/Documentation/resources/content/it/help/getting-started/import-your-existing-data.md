---
title: Importa i tuoi dati esistenti
description: Importa un CSV di aziende, persone, opportunità, attività o note. Associa le colonne e controlla ogni valore prima che un record venga salvato.
order: 4
updated: "2026-12-04"
related: [help/import/prepare-your-csv, help/import/update-existing-records, help/import/fix-import-errors]
source: 70e4dbe6b619
---

Un'importazione aggiunge record da un file CSV: {{ fact:import.record_types }}, fino a {{ fact:import.max_rows }} righe e {{ fact:import.max_file_size }} per file. Apri l'elenco, fai clic su **Importa / Esporta** e sull'importazione che porta il nome di quell'elenco, poi associa le colonne e controlla ogni valore prima che un record venga salvato.

:::who
{{ fact:roles.can.data.import }}
:::

::::steps
1. Apri l'elenco in cui vuoi importare: **Aziende**, **Persone**, **Opportunità**, **Attività** o **Note**.
2. Fai clic su **Importa / Esporta**, poi su **Importa aziende**. L'etichetta riporta il nome dell'elenco in cui ti trovi.
3. Trascina il file nell'area di caricamento o fai clic su **Scegli un file .CSV**, poi su **Continua**.
4. In **Associa**, controlla il campo **Associa a** accanto a ogni colonna. Le colonne con nomi corrispondenti si associano da sole. Scegli un altro attributo per cambiarne una, oppure fai clic sulla sua **×** per escludere la colonna. Fai clic su **Continua**.
5. In **Rivedi**, apri ogni colonna. I suoi valori sono divisi in **Tutti**, **Da rivedere**, **Modificati** e **Saltati**. Correggi un valore direttamente o saltalo, poi fai clic su **Continua**.
6. Controlla quanti record verranno creati e aggiornati, fai clic su **Avvia importazione**, poi di nuovo su **Avvia importazione** per confermare.
::::

![Il passo Map, con le colonne Name, Domain e LinkedIn del file associate agli attributi Name, Domains e LinkedIn, e un'anteprima dei valori Ramp e Retool](/help-assets/getting-started/import-your-existing-data-1.png)

Al termine, **Importazione completata** mostra quanti record sono stati creati, aggiornati e non riusciti.

![Import Complete con 2 creati, 0 aggiornati e 0 non riusciti, accanto al pulsante Continue with Rela](/help-assets/getting-started/import-your-existing-data-2.png)

Ogni importazione resta elencata in **Impostazioni dello spazio di lavoro**, **Cronologia importazioni**, con i suoi conteggi.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| File | Un solo file CSV, fino a {{ fact:import.max_rows }} righe e {{ fact:import.max_file_size }} |
| Tipi di record | {{ fact:import.record_types }}, un tipo di record per file |
| Record esistenti | Un'importazione può aggiornare i record che hai già invece di aggiungerne delle copie. Vedi [Aggiorna i record esistenti con un'importazione](/it/help/import/update-existing-records) |
| Valori segnalati dalla procedura | [Correggi gli errori di importazione](/it/help/import/fix-import-errors) li elenca uno per uno con la soluzione |
| Formato delle colonne | [Prepara il tuo file CSV](/it/help/import/prepare-your-csv) spiega intestazioni, date ed elenchi |
