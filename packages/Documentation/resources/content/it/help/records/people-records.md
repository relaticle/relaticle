---
title: Lavorare con i record delle persone
description: Un record persona conserva email, telefono, qualifica e azienda di chi lavora con te. La sua pagina raccoglie le sue attività, note e modifiche.
order: 2
updated: "2026-12-25"
related: [help/records/company-records, help/getting-started/add-your-first-person]
source: 07f33d56abb1
---

Un record persona contiene qualcuno con cui lavori: fino a {{ fact:records.max_emails }} indirizzi email per impostazione predefinita, un telefono, la qualifica, LinkedIn e la sua azienda. Fai clic su **Persone** nella barra laterale e poi su un nome per aprirne la pagina, dove **Modifica** cambia i dettagli e le schede contengono attività, note e cronologia.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Fai clic su **Persone** nella barra laterale. L'elenco mostra azienda, email e qualifica di ogni persona.
2. Fai clic su un nome per aprire la pagina della persona, oppure su **Apri l'anteprima** accanto per leggerla in un pannello laterale.
3. Per modificarla, fai clic su **Modifica**, cambia **Nome**, **Azienda**, **Email**, **Telefono**, **Qualifica**, **LinkedIn** o i tuoi attributi, e fai clic su **Salva**.
4. Se la sua azienda non è ancora in Relaticle, fai clic su **Crea azienda** accanto ad **Azienda**, compila i dati dell'azienda e salvala. L'azienda viene così scelta in **Azienda**, pronta da salvare con la persona.
::::

Puoi anche aggiungere una persona dalla scheda **Persone** di un'azienda, che la collega a quell'azienda, o molte insieme [con un'importazione](/it/help/import/what-each-record-type-needs).

## I campi

| Campo | Cosa contiene |
|---|---|
| **Nome** | Il nome della persona. L'unico campo obbligatorio |
| **Azienda** | L'unica azienda a cui appartiene. Rimanda alla pagina dell'azienda |
| **Email** | I suoi indirizzi email. L'importazione li usa per riconoscere le persone esistenti |
| **Telefono** | Un numero, con selezione del paese |
| **Qualifica** | Il suo ruolo |
| **LinkedIn** | Il suo profilo LinkedIn |

Anche ogni attributo personalizzato che il tuo spazio di lavoro aggiunge per le persone compare qui.

## La pagina del record

La pagina ha la stessa intestazione di un'azienda: **Modifica**, il pulsante **Azioni** (tre puntini) con **Copia l'URL della pagina**, **Copia l'ID del record** ed **Elimina record**, e i pulsanti a icona che aggiungono una nota o un'attività collegata. Se il tuo piano include le [sequenze](/it/help/sequences/enroll-people-in-a-sequence), lì trovi anche **Iscrivi alla sequenza**. Le sue schede sono **Panoramica**, **Cronologia**, **Attività** e **Note**, più **Email** e **Riunioni** quando la sincronizzazione di email e calendario è attiva. Una persona non ha una scheda **Persone**: per i colleghi, apri la sua azienda.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Nome | Obbligatorio |
| Email | Fino a {{ fact:records.max_emails }} per persona, a meno che non cambi **Numero massimo di valori** sull'attributo. Ogni indirizzo appartiene a una sola persona: uno che ha già un'altra persona viene rifiutato con "è già assegnato a un altro record" |
| Eliminare **Email** | **Email** è un attributo **Sistema**: puoi modificarlo in **Attributi personalizzati** ma non eliminarlo. **Telefono**, **Qualifica** e **LinkedIn** si possono disattivare |
| Azienda | Un'azienda per persona |
| Telefono | Un numero per persona |
