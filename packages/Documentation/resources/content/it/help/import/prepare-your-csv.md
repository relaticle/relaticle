---
title: Prepara il file CSV
description: Salva un CSV UTF-8 con i nomi delle colonne nella prima riga e un record per riga, e dai a ogni colonna il nome dell'attributo che riempie.
order: 1
updated: "2026-12-06"
related: [help/import/what-each-record-type-needs, help/import/fix-import-errors, help/getting-started/import-your-existing-data]
source: d164fbc2a4b4
---

Salva il file come CSV UTF-8 con i nomi delle colonne nella prima riga e un record per riga, fino a {{ fact:import.max_rows }} righe e {{ fact:import.max_file_size }}. Dai a ogni colonna il nome dell'attributo che riempie, così l'importazione la associa da sola.

::::steps
1. Tieni un solo tipo di record nel file: {{ fact:import.record_types }}. Ogni elenco ha la sua importazione.
2. Scrivi i nomi delle colonne nella prima riga. Una colonna che porta il nome di un attributo, come `Nome`, `Domini` o `Qualifica`, viene associata a quell'attributo da sola. [Colonne che ogni tipo di record può importare](/it/help/import/what-each-record-type-needs) le elenca.
3. Scrivi ogni valore nel formato che il suo attributo accetta, secondo la tabella qui sotto.
4. Salva come CSV UTF-8. In Excel, scegli **File**, **Salva con nome**, poi **CSV UTF-8**.
::::

## Formati dei valori

| Tipo di attributo | Scrivi | Esempio |
|---|---|---|
| Testo, Link | Il valore come deve apparire | `Head of Product` |
| Numero, Valuta | Cifre senza simbolo di valuta e senza separatore delle migliaia | `24000.50` |
| Data | `AAAA-MM-GG`. Funzionano anche le date con prima il giorno o prima il mese, una volta scelto **Europeo** o **Americano** in **Rivedi** | `2027-02-15` |
| Data e ora | `AAAA-MM-GG HH:MM:SS`, letto nel tuo fuso orario | `2027-01-10 09:00:00` |
| Email, Domini | Uno o più valori, separati da virgole | `karim@ramp.com, k@ramp.com` |
| Numero di telefono | Il numero come deve apparire | `+1 212 555 0101` |
| Menu a tendina, Pulsanti di opzione, Pulsanti di selezione | L'etichetta di un'opzione, con maiuscole o minuscole a piacere | `Qualification` |
| Selezione multipla, Elenco di caselle di controllo | Etichette delle opzioni, separate da virgole | `Referral, Event` |
| Inserimento tag | Tag separati da virgole. Un tag nuovo si aggiunge all'elenco | `enterprise, renewal` |
| Casella di controllo, Interruttore | `true`, `false`, `yes`, `no`, `1` o `0` | `yes` |

Metti tra virgolette un valore che contiene una virgola: `"Acme, Inc."`. Una cella lasciata vuota lascia vuoto quell'attributo in un nuovo record.

## Parti da un'esportazione

Un'esportazione dello stesso elenco è un buon modello. Fai clic su **Importa / Esporta**, poi sull'esportazione di quell'elenco. La sua colonna `ID` viene associata a **ID record**, che [aggiorna quei record](/it/help/import/update-existing-records) invece di aggiungerne copie, e ogni attributo personalizzato ha la sua colonna. Le colonne di collegamento come **Responsabile** contengono nomi e non ID o email, quindi in **Associa** togli la loro associazione con la **×**. Elimina le righe che non vuoi cambiare, modifica le altre e importa il file.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| File | Un file CSV, fino a {{ fact:import.max_rows }} righe e {{ fact:import.max_file_size }}. Dividi un file più grande e importa ogni parte |
| Codifica | Solo UTF-8. Un'altra codifica viene rifiutata al caricamento, indicando la prima riga che non riesce a leggere |
| Nomi delle colonne | Restano solo le lettere dalla a alla z, le cifre, gli spazi, `-` e `_`, quindi `Città` arriva come `Citt` e va associata a mano. Due colonne con lo stesso nome vengono rifiutate, e una colonna senza nome diventa `Column_1`, `Column_2` e così via |
| Righe vuote | Vengono saltate, ovunque si trovino nel file |
| Tipi di record | Uno per file |
| Date | Un formato per colonna: ISO, europeo o americano |
| Numeri | Un separatore decimale per colonna. Con **Punto**, `1.500` vale 1,5, quindi scegli **Virgola** per un file che scrive `1.500,00` |
