---
title: Colonne che ogni tipo di record può importare
description: Ogni importazione richiede una colonna Nome o Titolo. Le altre riempiono attributi o collegano le righe ad aziende, persone, opportunità e membri.
order: 2
updated: "2026-12-04"
related: [help/import/prepare-your-csv, help/import/update-existing-records, help/import/fix-import-errors]
source: 9849003651a1
---

Ogni importazione richiede una colonna associata: **Nome** per aziende, persone e opportunità, e **Titolo** per attività e note. Ogni altra colonna associata riempie un attributo, collega la riga a un altro record tramite **Abbina per**, oppure indica come **ID record** il record da aggiornare.

| Tipo di record | Colonna obbligatoria | Aggiorna un record trovato per |
|---|---|---|
| Aziende | Nome | ID record, dominio |
| Persone | Nome | ID record, email, telefono |
| Opportunità | Nome | ID record |
| Attività | Titolo | ID record |
| Note | Titolo | Mai: ogni riga aggiunge una nota |

## Collega una colonna ai record esistenti

| Tipo di record | Collegamenti che puoi associare |
|---|---|
| Aziende | **Responsabile** |
| Persone | **Azienda** |
| Opportunità | **Azienda**, **Referente** |
| Attività | **Aziende**, **Persone**, **Opportunità**, **Assegnatario** |
| Note | **Aziende**, **Persone**, **Opportunità** |

Anche un attributo personalizzato di tipo Record è un collegamento, e si associa allo stesso modo.

Una colonna di collegamento si associa da sola con **ID record** selezionato, che funziona solo quando la colonna contiene ID presi da un'esportazione. Scegli invece il campo che contiene il tuo file:

::::steps
1. In **Associa**, apri l'attributo accanto alla colonna di collegamento, come **Azienda**.
2. Passa il puntatore sul collegamento nell'elenco per aprire **Abbina per**.
3. Scegli il campo che contiene la tua colonna: **ID record**, **Dominio**, **Email**, **Telefono** o **Nome**.
::::

| Abbina per | Vale per | Quando nessun record corrisponde |
|---|---|---|
| **ID record** | Ogni collegamento | Il valore viene segnalato in **Rivedi** e non viene collegato |
| **Dominio** | Aziende | Viene aggiunta e collegata un'azienda con quel dominio |
| **Email**, **Telefono** | Persone | Viene aggiunta e collegata una persona con quell'email o quel telefono |
| **Email** | Responsabile, Assegnatario | Il valore viene segnalato. Solo i membri dello spazio di lavoro possono essere responsabili e assegnatari |
| **Nome** | Aziende, persone | Viene aggiunto un nuovo record, anche quando ne esiste già uno con quel nome. Le righe dello stesso file che riportano quel nome condividono il nuovo record |

## File di esempio

Questi file sono stati importati come mostrato, ciascuno con i collegamenti impostati su **Dominio** o **Email**. I nomi delle colonne vengono da uno spazio di lavoro con i nomi degli attributi in inglese.

```
Name,Domain,LinkedIn,Account Owner
Ramp,ramp.com,https://www.linkedin.com/company/ramp,pro@relaticle.test
Loom,loom.com,https://www.linkedin.com/company/loom,pro@relaticle.test
```

```
Name,Email,Phone,Job Title,Company
Karim Atiyeh,karim@ramp.com,+1 212 555 0101,CTO,ramp.com
Joe Thomas,joe@loom.com,+1 415 555 0102,CEO,loom.com
```

```
Name,Company,Point of Contact,Amount,Stage,Close Date
Ramp Expense Sync,ramp.com,karim@ramp.com,24000,Qualification,2027-02-15
```

```
Title,Assignee,Company,Due Date,Priority,Status
Send Ramp the security questionnaire,pro@relaticle.test,ramp.com,2027-01-10 09:00:00,High,To do
```

```
Title,Company,Person
Notes from the Ramp discovery call,ramp.com,karim@ramp.com
```

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Tipi di record | {{ fact:import.record_types }}, uno per file |
| Responsabili e assegnatari | Solo membri dello spazio di lavoro, per email o ID record. Un indirizzo che non appartiene a nessun membro viene segnalato |
| Collegamenti alle opportunità | Attività e note collegano le opportunità solo per ID record |
| Note | Sempre aggiunte come nuove note, anche con una colonna `ID` |
| Record collegati che aggiunge | Un'azienda aggiunta tramite **Dominio** o una persona aggiunta tramite **Email** o **Telefono** prende quel valore come nome e non contiene altro. Importa prima aziende e persone per evitarlo |
