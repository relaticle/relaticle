---
title: Avvia una sequenza da un trigger
description: Proponi un record per una sequenza quando viene creato o quando un campo cambia, poi verifica ogni corrispondenza o lascia partire da sole quelle chiare.
order: 5
updated: "2026-12-25"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/custom-attributes/edit-the-options-in-a-select-field]
source: 7ba3a712979a
---

Apri la sequenza e fai clic su **Aggiungi un trigger** nella prima scheda. Ogni nuova corrispondenza aspetta poi la tua verifica prima che inizi qualcosa.

:::who
{{ fact:roles.can.members.manage }} I membri possono preparare il trigger, e un proprietario o un amministratore lo attiva.
:::

Per esempio, un'opportunità passa a Proposta e la sequenza "Follow-up della proposta" la propone.

## Configuralo

::::steps
1. Nell'editor, fai clic su **Aggiungi un trigger** nella prima scheda.
2. Scegli il **Tipo di record** e l'**Evento**: un record viene creato, oppure un campo a scelta singola passa a un valore che scegli tu.
3. Per restringere, aggiungi filtri in **Solo i record che superano questo filtro**, per esempio un importo maggiore di 1.000.
4. In **Origini**, decidi se contano anche le importazioni e la sincronizzazione della casella.
5. Pubblica la sequenza.
6. Come proprietario o amministratore, riapri la scheda e fai clic su **Attiva**.
::::

## Verifica le corrispondenze

Ogni corrispondenza aspetta in **Destinatari** finché qualcuno non fa clic su **Accetta e avvia** o **Scarta**. Chi ha attivato il trigger riceve una notifica in **Notifiche**.

Quando ti fidi del trigger, fai clic su **Avvia da solo**. Ogni corrispondenza chiara parte allora senza verifica, e il responsabile dell'esecuzione sei tu. Una corrispondenza che richiede una decisione aspetta ancora, come un'opportunità senza una persona.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Record esistenti | Solo i record che cambiano dopo l'attivazione del trigger. Quelli che corrispondono già non vengono mai proposti |
| Campi | Solo campi a scelta singola |
| Date nei filtri | Date esatte. Un periodo mobile come "questa settimana" non è disponibile |
| Nuova versione | Parte con il trigger disattivato |
| **Nuove iscrizioni** disattivate | Il trigger aspetta |
| Casella | Un'esecuzione avviata da un trigger invia dalla casella predefinita del suo responsabile |
| Passaggi che vanno avanti senza una persona | Richiedono comunque la propria [attivazione](/it/help/sequences/let-steps-run-without-a-person) |
