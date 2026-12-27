---
title: Correggi gli errori di importazione
description: Cosa significa ogni caricamento rifiutato e ogni valore segnalato, come correggerlo o saltarlo in Rivedi e come scaricare le righe non riuscite.
order: 4
updated: "2026-12-27"
related: [help/import/prepare-your-csv, help/import/what-each-record-type-needs, help/import/update-existing-records]
source: 9ceceecabd5b
---

Correggi o salta ogni valore che l'importazione segnala in **Rivedi** prima di fare clic su **Avvia importazione**, perché un valore ancora segnalato non viene importato. Le righe che non riescono durante l'importazione tornano come CSV con **Scarica le righe non riuscite**, così puoi correggerle e importare solo quelle righe.

:::who
{{ fact:roles.can.data.import }}
:::

## Il caricamento viene rifiutato

Il messaggio compare sotto l'area di caricamento.

| Messaggio | Soluzione |
|---|---|
| Sono consentite al massimo {{ fact:import.max_rows }} righe. | Dividi il file in parti di al massimo {{ fact:import.max_rows }} righe e importale una per una |
| La riga 2 non è testo UTF-8. In Excel, scegli File > Salva con nome > CSV UTF-8, poi carica di nuovo il file. | Salva il file come CSV UTF-8, come dice il messaggio, e caricalo di nuovo |
| La prima riga viene letta come nomi delle colonne e questo file non ha righe sotto. Aggiungi un record per riga, poi carica di nuovo il file. | Scrivi i nomi delle colonne nella prima riga e, sotto, un record per riga |
| Il file CSV è vuoto | Il file non ha nomi di colonna. Esportalo di nuovo dalla sua origine |
| Trovati nomi di colonna duplicati. | Rinomina una delle colonne che hanno lo stesso nome |

Un file oltre {{ fact:import.max_file_size }} viene rifiutato al caricamento. Dividilo allo stesso modo.

## Associa non va avanti

| Cosa vedi | Soluzione |
|---|---|
| **Obbligatorio: Nome** (o **Titolo**) e **Continua** disattivato | Associa una colonna a Nome, o a Titolo per attività e note |
| **Evita di creare record duplicati** | Fai clic su **Torna indietro** e associa una colonna di corrispondenza, oppure su **Continua senza associare** per aggiungere ogni riga come nuova. Vedi [Aggiorna i record esistenti con un'importazione](/it/help/import/update-existing-records) |
| Una colonna non è stata associata | Apri il suo elenco **Associa a** e scegli l'attributo |

## Valori segnalati in Rivedi

Un valore segnalato ha un segnale di avviso, e la sua colonna ha un punto nell'elenco a sinistra. Apri la colonna e la sua scheda **Da rivedere**, poi passa il puntatore sul segnale di avviso per leggere il messaggio.

::::steps
1. Scrivi sopra il valore, oppure scegli un'opzione per un attributo a scelta. La correzione vale per ogni riga che contiene quel valore e lo sposta in **Modificati**.
2. Oppure fai clic su **Salta questo valore** per importare quelle righe senza di esso. Il valore passa in **Saltati**.
3. Fai clic su **Continua** quando **Da rivedere** mostra 0 in ogni colonna.
::::

| Messaggio | Soluzione |
|---|---|
| Il campo Email deve essere un indirizzo email valido. | Correggi l'indirizzo, oppure saltalo |
| Formato numero non valido. Atteso: Punto | Togli lettere e simboli di valuta. Se il file scrive `24,50`, imposta **Separatore decimale** su **Virgola** |
| Scelta non valida. Deve essere una tra: ... | Scegli una delle opzioni elencate, oppure aggiungi prima l'opzione all'attributo e carica di nuovo il file |
| Formato data non valido. Atteso: Standard ISO | Imposta **Formato data** su **Europeo** (prima il giorno) o **Americano** (prima il mese). Poi correggi ogni data ancora segnalata |
| Questo attributo contiene al massimo 5 valori. | La cella ha più valori del **Numero massimo di valori** dell'attributo. Saltala, oppure togli i valori in più nel file, oppure alza il massimo in **Attributi personalizzati**, e carica di nuovo il file |
| Nessuna corrispondenza in Azienda per ID record 'ramp.com' | La colonna contiene domini, non ID. Torna con **Indietro** ad **Associa** e scegli **Dominio** sotto **Abbina per** |
| Il valore deve essere vero o falso (accettati: true, false, 1, 0, yes, no). | Scrivi `true`, `false`, `yes`, `no`, `1` o `0` |

Una data come `03/04/2027` vale 3 aprile con **Europeo** e 4 marzo con **Americano**, quindi imposta il formato prima di correggere qualsiasi cosa. Le date scritte come `AAAA-MM-GG` si leggono in un solo modo.

## Righe che non riescono durante l'importazione

**Importazione completata** conta le righe non riuscite, e **Scarica le righe non riuscite** te le restituisce come CSV con le tue colonne e una colonna **Errore d'importazione**. Lo stesso file resta in **Impostazioni dello spazio di lavoro**, **Cronologia importazioni**, **Righe non riuscite**. Correggi quelle righe e importa solo quelle. Le righe riuscite sono già salvate.

| Errore d'importazione | Soluzione |
|---|---|
| Name is required and was empty. | Inserisci il nome. Una cella obbligatoria vuota non viene segnalata in **Rivedi** |
| Una data non valida per il formato scelto | Scrivi la data come `AAAA-MM-GG`, imposta **Formato data** su **Standard ISO** per quella colonna e importa di nuovo la riga |
| Un valore che ha già un altro record | Ogni email e ogni dominio appartengono a un solo record. Togli il valore oppure fai corrispondere quel record |

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Annulla | Non disponibile. Importa prima poche righe e controllale |
| Valori segnalati lasciati come sono | Non vengono importati, senza alcun errore. Un nuovo record lascia vuoto l'attributo, un aggiornamento mantiene il valore salvato, e un Nome o Titolo segnalato fa fallire una nuova riga |
| Date corrette | Una data corretta in **Rivedi** viene importata con qualsiasi **Formato data** |
| File | Fino a {{ fact:import.max_rows }} righe e {{ fact:import.max_file_size }}. Vedi [Prepara il file CSV](/it/help/import/prepare-your-csv) |
| Cronologia | **Cronologia importazioni** elenca ogni esecuzione con i conteggi di totale, creati, aggiornati, saltati e non riusciti |
