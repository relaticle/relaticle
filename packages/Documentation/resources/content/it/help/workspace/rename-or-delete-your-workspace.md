---
title: Rinomina, crea o elimina uno spazio di lavoro
description: Il proprietario rinomina uno spazio di lavoro e lo elimina, con un periodo per annullare. Crea spazio di lavoro ne apre un altro con i suoi record.
order: 2
updated: "2026-12-25"
related: [help/workspace/manage-members-and-roles, help/workspace/billing-and-plans, help/records/export-your-data]
source: 363f1b7bb71d
---

Il proprietario rinomina uno spazio di lavoro in **Impostazioni dello spazio di lavoro**, **Generale**, e lo elimina da lì con {{ fact:deletion.grace_days }} giorni per annullare, tranne uno spazio personale o con un piano fatturato da Relaticle. **Crea spazio di lavoro**, nel menu sotto il suo nome, ne apre un altro, fino a {{ fact:workspaces.max_owned }} di cui sei proprietario.

## Rinominalo

:::who
{{ fact:roles.can.workspace.manage }}
:::

::::steps
1. Fai clic sul nome del tuo spazio di lavoro in cima alla barra laterale, poi su **Impostazioni dello spazio di lavoro**. Si apre la scheda **Generale**.
2. Cambia **Nome dello spazio di lavoro**, **Slug dello spazio di lavoro** o entrambi. Lo slug accetta solo lettere minuscole, numeri e trattini.
3. Fai clic su **Salva**.
::::

![La sezione Nome dello spazio di lavoro con i campi del nome e dello slug, il prefisso URL dello slug e il suggerimento sul formato](/help-assets/workspace/rename-or-delete-your-workspace-1.png)

Lo slug è la parte di ogni URL dello spazio di lavoro dopo il dominio. I vecchi link e i segnalibri smettono di funzionare quando lo cambi, quindi condividi il nuovo indirizzo.

Quando il tuo piano include le sequenze, proprietari e amministratori trovano in questa scheda anche **Indirizzo postale**. Compare sotto ogni email che una [sequenza](/it/help/sequences/let-steps-run-without-a-person#che-cosa-contiene-ogni-email) invia.

## Crea un altro spazio di lavoro

::::steps
1. Fai clic sul nome del tuo spazio di lavoro in cima alla barra laterale, poi su **Crea spazio di lavoro**.
2. Inserisci un **Nome dell'azienda** e un **Identificativo dello spazio di lavoro**, che diventa lo slug, poi fai clic su **Continua**.
3. Se compare un passaggio per la casella di posta, collegane una o saltalo. Poi scegli per cosa userai Relaticle, invita il tuo team se vuoi e fai clic su **Inizia**.
::::

Record, attributi personalizzati, membri e piani restano nello spazio di lavoro a cui appartengono. Il tuo profilo e le impostazioni di accesso sono gli stessi in ogni spazio di lavoro. Il menu sotto il nome dello spazio di lavoro elenca tutti gli spazi di cui fai parte, e un clic su uno ti ci porta.

## Eliminalo

:::who
{{ fact:roles.can.workspace.manage }}
:::

::::steps
1. In **Impostazioni dello spazio di lavoro**, **Generale**, scorri fino alla sezione **Elimina spazio di lavoro** e fai clic su **Elimina spazio di lavoro**.
2. Fai di nuovo clic su **Elimina spazio di lavoro** nella finestra. La sezione mostra poi la data di eliminazione e un pulsante **Annulla eliminazione**.
::::

Dopo {{ fact:deletion.grace_days }} giorni lo spazio di lavoro, i suoi record e i suoi attributi personalizzati vengono rimossi per sempre, quindi [esporta i tuoi record](/it/help/records/export-your-data) prima, se vuoi conservarli. Programmare l'eliminazione revoca anche tutti gli inviti in attesa e, su Relaticle Cloud, annulla l'abbonamento alla fine del periodo pagato.

**Annulla eliminazione**, poi **Conferma**, mantiene lo spazio di lavoro e tutti i suoi dati. Su Relaticle Cloud non riattiva l'abbonamento annullato. Finché il periodo pagato è in corso, scegli **Mantieni** con il nome del piano nella pagina **Fatturazione**. Quando è finito, abbonati di nuovo.

Non puoi eliminare il tuo spazio di lavoro personale originale da questa pagina. Viene eliminato insieme al tuo account.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Chi | Solo il proprietario rinomina o elimina uno spazio di lavoro, e solo il proprietario vede **Elimina spazio di lavoro** |
| Spazio di lavoro personale | Il primo spazio di lavoro che hai creato non si può eliminare qui, quindi la sezione non compare |
| Piano fatturato da Relaticle | Lo spazio di lavoro non si può eliminare finché non chiudiamo il piano |
| Periodo di tolleranza | {{ fact:deletion.grace_days }} giorni, poi l'eliminazione non si può annullare |
| Spazi di lavoro di cui sei proprietario | Fino a {{ fact:workspaces.max_owned }}. **Crea spazio di lavoro** mostra poi "Limite di spazi di lavoro raggiunto" |
| Nome | Non può contenere un link web. Un semplice dominio come `acme.com` va bene |
| Slug | Lettere minuscole, numeri e trattini, non usato da un altro spazio di lavoro e non una parola riservata |
| Inviti | Non se ne possono inviare mentre un'eliminazione è programmata |
