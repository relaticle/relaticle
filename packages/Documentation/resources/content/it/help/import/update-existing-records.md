---
title: Aggiorna i record esistenti con un'importazione
description: Un'importazione aggiorna un record invece di copiarlo quando una riga corrisponde per ID record, email, telefono o dominio. Le note sono sempre nuove.
order: 3
updated: "2026-12-04"
related: [help/import/what-each-record-type-needs, help/import/fix-import-errors, help/records/export-your-data]
source: 2135a40ac59f
---

Un'importazione aggiorna un record invece di aggiungerne una copia quando una riga gli corrisponde: le persone per ID record, email o telefono, le aziende per ID record o dominio, e le opportunità e le attività per ID record. Prima di **Avvia importazione**, il riepilogo mostra quanti record verranno creati e quanti aggiornati.

:::who
{{ fact:roles.can.data.import }}
:::

::::steps
1. Metti nel file una colonna di corrispondenza: una colonna `ID` da un'esportazione, oppure le email delle persone o i domini delle aziende.
2. Carica il file. In **Associa**, controlla che la colonna sia associata a **ID record**, **Email**, **Telefono** o **Domini**.
3. In **Rivedi**, correggi o salta i valori che l'importazione segnala, poi fai clic su **Continua**.
4. Leggi il riepilogo. "1 da aggiornare" significa che una riga ha trovato il suo record. Fai clic su **Avvia importazione**, poi conferma con **Avvia importazione**.
::::

Quando sono associate più colonne di corrispondenza, l'importazione usa solo la prima tra ID record, email, dominio e telefono, per ogni riga. Un file senza una colonna di corrispondenza per il suo tipo di record apre **Evita di creare record duplicati** quando fai clic su **Continua** in **Associa**. Fai clic su **Torna indietro** per associarne una, oppure su **Continua senza associare** per aggiungere ogni riga come nuova.

## Cosa cambia un aggiornamento

| Nel file | Cosa succede al record |
|---|---|
| Un valore in una colonna associata | Sostituisce il valore salvato |
| Una cella vuota in una colonna associata | Svuota quell'attributo. Nome, Titolo e collegamenti mantengono il loro valore |
| Una colonna che non hai associato, o un valore che hai saltato in **Rivedi** | Lascia il valore salvato com'è |
| Nuove email, nuovi domini o nuove opzioni di una selezione multipla | Si aggiungono a quelli che il record ha già |
| Record indicati in una colonna che ne collega diversi | Si aggiungono ai record che collega già. Una colonna che collega un solo record lo sostituisce |
| Due righe che corrispondono allo stesso record | La riga successiva aggiorna ciò che ha scritto la precedente |
| Un ID record che non corrisponde a nessun record | Salta la riga. **Cronologia importazioni** la conta tra i **Saltati** |

## Aggiorna da un'esportazione

La corrispondenza più sicura è l'ID record, perché due record non ne condividono mai uno.

1. Esporta l'elenco, come in [Esportare i record in CSV o Excel](/it/help/records/export-your-data). Il file ha una colonna `ID`.
2. Cambia i valori, elimina le righe che non stai cambiando e lascia `ID` com'è.
3. Importa il file. `ID` viene associata a **ID record** da sola.

```
ID,Name,Email,Job Title
01m912vg8j39v9w3t9sx8ff1t3,Karim Atiyeh,karim.atiyeh@ramp.com,
```

Questa riga ha aggiunto `karim.atiyeh@ramp.com` accanto alla prima email di Karim e ha svuotato la sua Qualifica. Quando una riga del file ha un `ID`, una riga con `ID` vuoto viene saltata. Importa i nuovi record in un file separato.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Opportunità e attività | Corrispondenza solo per ID record |
| Note | Mai aggiornate. Ogni riga aggiunge una nota, anche con una colonna `ID` |
| Record eliminati | Non vengono trovati. Una riga il cui ID record appartiene a un record eliminato viene saltata. Una riga la cui email, il cui telefono o il cui dominio appartiene a uno di essi aggiunge un nuovo record |
| Annulla | Non disponibile. Importa prima poche righe e controllale |
| Email e domini di altri record | Ogni email e ogni dominio appartengono a un solo record. Una riga che corrisponde a un record per ID ma contiene un'email o un dominio di un altro record non riesce, e compare in **Scarica le righe non riuscite** |
