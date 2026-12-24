---
title: Iscrivi le persone a una sequenza
description: Avvia una sequenza pubblicata per un record o per un intero elenco. Vedi il piano di ogni record con le date reali prima che inizi qualcosa.
order: 2
updated: "2026-12-24"
related: [help/sequences/work-through-the-steps, help/sequences/start-a-sequence-from-a-trigger, help/sequences/create-a-sequence]
source: 301a252a7a47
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
- Chiedi a Rela, l'assistente IA integrato, per esempio "iscrivi Maya Brooks al seguito della demo".

Un record può essere una persona, un'azienda o un'opportunità. Per un'azienda o un'opportunità, scegli tu chi riceve le email.

## Controlla il piano

La finestra elenca i record da un lato e il piano del record scelto dall'altro. Puoi cambiare il testo o un'attesa solo per quel record. Un passaggio che va avanti senza una persona non si può cambiare lì.

| Segno | Significato |
|---|---|
| **Pronto** | Parte quando fai clic su **Iscrivi** |
| **Da verificare** | Devi ancora scegliere qualcosa, come la persona o l'indirizzo email |
| **Saltato** | Non può partire ora. Il motivo è indicato |

Se una persona ha un solo indirizzo email, viene scelto per te. Se ne ha più di uno, scegli tu.

Se la persona ha già passaggi aperti in un'altra sequenza, la nuova esecuzione aspetta che il suo responsabile faccia clic su **Avvia comunque**.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Record alla volta | Fino a {{ fact:sequences.max_records }} |
| Stesso record due volte | Una sola esecuzione aperta per sequenza. Quando è terminata, **Ricomincia** ne avvia una nuova |
| Iscrizioni in corso | Mantengono la versione con cui sono iniziate. Pubblicare cambia solo le nuove |
| **Nuove iscrizioni** disattivate | Impedisce a nuovi record di iniziare. Quelle in corso proseguono |
| Rela | Un'esecuzione che invia email da sola ha un proprio pulsante di approvazione, separato dal resto del piano |
