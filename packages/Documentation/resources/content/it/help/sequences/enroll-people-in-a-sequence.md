---
title: Iscrivi le persone a una sequenza
description: Avvia una sequenza pubblicata per una persona o fino a mille. Scegli la casella da cui invia e il giorno di inizio, e controlla prima le date.
order: 2
updated: "2026-12-25"
related: [help/sequences/work-through-the-steps, help/sequences/start-a-sequence-from-a-trigger, help/sequences/let-steps-run-without-a-person]
source: 794cb523f9ce
---

Apri la sequenza, fai clic su **Iscrivi**, cerca un record e controlla il suo piano. Quando le date vanno bene, fai di nuovo clic su **Iscrivi** e parte la prima attesa.

:::who
{{ fact:roles.can.records.create }}
:::

## Avviala per uno o per molti

Puoi partire da quattro punti:

- Nella sequenza, fai clic su **Iscrivi** e cerca i record.
- In un elenco come **Persone**, seleziona le righe e fai clic su **Iscrivi alla sequenza**.
- Nella pagina di un record, fai clic sull'icona **Iscrivi alla sequenza**.
- Chiedi a Rela, l'assistente IA integrato, per esempio "iscrivi Maya Brooks al follow-up della demo".

Un record può essere una persona, un'azienda o un'opportunità. Per un'azienda o un'opportunità, scegli tu chi riceve le email.

![La finestra di iscrizione con due persone pronte. Invia da e Inizia il sono in alto, e il piano di una persona mostra la data di ogni passaggio](/help-assets/sequences/enroll-people-in-a-sequence-1.png)

## Scegli la casella e il giorno

**Invia da** compare quando la sequenza invia email. Elenca le tue caselle e quelle dei colleghi che hanno consentito questa sequenza.

Se scegli la casella di un collega, quel collega diventa il responsabile delle persone che iscrivi. Le loro risposte, le bozze e le attività vanno a quel collega.

Se la casella che ti serve non c'è ancora, chiedila: il pulsante porta il nome del collega, per esempio **Chiedi a Sofia**. Il collega trova la domanda in **Notifiche**, sotto **Richieste**, e fa clic su **Consenti** o **Rifiuta**. Dopo il consenso, chiunque possa iscrivere persone a questa sequenza può inviare da quella casella, finché il collega [non lo ferma](/it/help/sequences/let-steps-run-without-a-person#consenti-una-casella).

**Inizia il** imposta il giorno in cui parte la sequenza. È oggi, a meno che tu non scelga un giorno successivo.

## Controlla il piano

La finestra elenca i record da un lato e il piano del record scelto dall'altro. Puoi cambiare il testo o un'attesa solo per quel record. Un passaggio che va avanti senza una persona non si può cambiare lì.

| Segno | Significato |
|---|---|
| **Pronto** | Parte quando fai clic su **Iscrivi** |
| **Da verificare** | Devi ancora scegliere qualcosa, come la persona o l'indirizzo email |
| **Saltato** | Non può partire ora. Il motivo è indicato |

Se una persona ha un solo indirizzo email, viene scelto per te. Se ne ha più di uno, fai clic su **Scegli un indirizzo** e prendine uno. Con **Nessun indirizzo**, i passaggi email che Relaticle invierebbe restano bloccati.

Se la persona ha già passaggi aperti in un'altra sequenza, la nuova esecuzione aspetta che il suo responsabile faccia clic su **Avvia comunque**.

## Avvia un elenco lungo

In un elenco, mostra fino a 100 righe per pagina e spunta la casella in alto per selezionarle tutte. Vai alla pagina successiva e spuntala anche lì. La selezione resta da una pagina all'altra.

Se selezioni più di {{ fact:sequences.max_records }} record, la finestra chiede solo la sequenza, la casella e il giorno. Mostra anche il giorno in cui parte la prima email all'ultima persona, perché le email partono a qualche minuto di distanza.

Fai clic su **Iscrivi**. Le persone pronte partono in background, e puoi chiudere la finestra. Alla fine vedi quante sono partite, quante richiedono una scelta e quante sono state saltate.

Fai clic su **Verifica** per sistemare quelle che richiedono una scelta, {{ fact:sequences.max_records }} alla volta. Se hai chiuso la finestra, le trovi in **Destinatari** nella sequenza. Lì le vedi solo tu, per {{ fact:sequences.review_days }} giorni.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Record alla volta | Fino a {{ fact:sequences.max_selection }} da un elenco. Nella sequenza stessa, fino a {{ fact:sequences.max_records }} |
| Aziende | Un'azienda ha bisogno di una persona collegata prima di poter partire |
| Stesso record due volte | Una sola esecuzione aperta per sequenza. Quando è terminata, **Ricomincia** ne avvia una nuova |
| Iscrizioni in corso | Mantengono la versione con cui sono iniziate. Pubblicare cambia solo le nuove |
| **Nuove iscrizioni** disattivate | Impedisce a nuovi record di iniziare. Quelli in corso proseguono, a meno che tu non interrompa anche loro |
| Rela | Iscrive fino a {{ fact:sequences.max_records }} record alla volta, solo dalla tua casella. Un'esecuzione che invia email da sola ha un proprio pulsante di approvazione, separato dal resto del piano |
