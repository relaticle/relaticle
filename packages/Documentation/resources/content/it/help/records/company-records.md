---
title: Lavorare con i record delle aziende
description: Un record azienda contiene un'attività, il suo responsabile e i suoi domini. La sua pagina raccoglie persone, attività, note e modifiche collegate.
order: 1
updated: "2026-12-25"
related: [help/records/people-records, help/getting-started/create-your-first-company, help/records/see-who-changed-a-record]
source: a29e58a4a631
---

Un record azienda contiene un'attività commerciale a cui vendi o con cui lavori: il suo responsabile, fino a {{ fact:records.max_domains }} domini per impostazione predefinita, il suo LinkedIn e ogni persona, attività e nota collegata. Per modificarne i dettagli, aprila da **Aziende** nella barra laterale e fai clic su **Modifica**.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Fai clic su **Aziende** nella barra laterale. **Tutte le aziende** elenca ogni azienda, dalla più recente.
2. Fai clic sul nome di un'azienda per aprirne la pagina, oppure su **Apri l'anteprima** accanto al nome per leggerla in un pannello laterale senza lasciare l'elenco.
3. Per modificarla, fai clic su **Modifica**, cambia **Nome**, **Responsabile**, **ICP**, **Domini**, **LinkedIn** o i tuoi attributi, e fai clic su **Salva**.
4. Per aggiungere una persona che ci lavora, apri la scheda **Persone** e fai clic su **Nuovo**. La persona viene collegata a questa azienda.
::::

![Una pagina azienda con Details a sinistra e le schede Overview, Activity, People, Tasks, Notes, Emails e Meetings a destra](/help-assets/records/company-records-1.png)

## I campi

| Campo | Cosa contiene |
|---|---|
| **Nome** | Il nome dell'azienda. L'unico campo obbligatorio |
| **Responsabile** | Il membro che si occupa dell'azienda. **Nuovo** imposta te |
| **ICP** | Un interruttore per "corrisponde al nostro profilo di cliente ideale", utile come filtro dell'elenco |
| **Domini** | I domini web dell'azienda. L'importazione li usa per riconoscere le aziende esistenti |
| **LinkedIn** | La pagina LinkedIn dell'azienda |

Anche ogni attributo personalizzato che il tuo spazio di lavoro aggiunge per le aziende compare qui.

## La pagina del record

A sinistra trovi **Dettagli**, **Informazioni sul record** (chi ha creato l'azienda e quando) e, con la sincronizzazione di email e calendario attiva, **Analisi delle comunicazioni**. Sopra ci sono **Modifica** e il pulsante **Azioni** (tre puntini) con **Copia l'URL della pagina**, **Copia l'ID del record** ed **Elimina record**. Sotto il nome, due pulsanti a icona aggiungono una nota o un'attività collegata. Con l'email attiva, accanto c'è anche **Scrivi email**. Se il tuo piano include le [sequenze](/it/help/sequences/enroll-people-in-a-sequence), lì trovi anche **Iscrivi alla sequenza**.

| Scheda | Cosa mostra |
|---|---|
| **Panoramica** | La pagina si apre qui: punti salienti, la prossima attività in scadenza e le ultime modifiche, note, attività ed email, ognuna con **Vedi tutto** |
| **Cronologia** | Le modifiche all'azienda, dalla più recente, degli ultimi {{ fact:activity.retention_days }} giorni. Vedi [Vedere chi ha modificato un record](/it/help/records/see-who-changed-a-record) |
| **Persone** | Le persone di questa azienda, con **Nuovo** e **Cerca** |
| **Attività**, **Note** | Le attività e le note collegate qui, con **Nuovo**, **Collega** per una che esiste già, e **Cerca** |
| **Email**, **Riunioni** | Email e riunioni collegate all'azienda, quando la sincronizzazione di email e calendario è attiva |

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Nome | Obbligatorio |
| Domini | Fino a {{ fact:records.max_domains }} per azienda, a meno che non cambi **Numero massimo di valori** sull'attributo. Ogni dominio appartiene a una sola azienda: uno che ha già un'altra azienda viene rifiutato con "è già assegnato a un altro record" |
| Eliminare **Domini** | **Domini** è un attributo **Sistema**: puoi modificarlo in **Attributi personalizzati** ma non eliminarlo. **ICP** e **LinkedIn** si possono disattivare |
| Responsabile | Un membro per azienda |
| Opportunità | La pagina azienda non ha una scheda opportunità. Filtra **Opportunità** per **Azienda** per elencarle |
| Logo | Viene preso dal dominio dell'azienda nelle installazioni con una fonte di loghi configurata. Non puoi caricarlo |
| Eliminare un'azienda | Le sue persone, opportunità, attività e note restano. Vedi [Ripristinare un record eliminato](/it/help/records/restore-deleted-records) |
