---
title: Gestisci membri e ruoli
description: Proprietari e amministratori invitano persone, cambiano ruoli e rimuovono membri nella scheda Membri. Tutti tranne il proprietario hanno un ruolo.
order: 1
updated: "2026-12-25"
related: [help/getting-started/invite-your-team, help/workspace/rename-or-delete-your-workspace]
source: 259e5e6069e6
---

Proprietari e amministratori invitano persone, cambiano ruoli e rimuovono membri nella scheda **Membri** di **Impostazioni dello spazio di lavoro**, invitando fino a {{ fact:members.max_invites }} indirizzi email alla volta. Solo il proprietario può nominare qualcuno amministratore, cambiare il ruolo di un amministratore o rimuovere un altro amministratore.

:::who
{{ fact:roles.can.members.manage }}
:::

Per invitare persone, segui i passaggi in [Invita il tuo team](/it/help/getting-started/invite-your-team).

## I quattro ruoli

{{ fact:roles.matrix }}

Tutti tranne il proprietario hanno un solo ruolo: Amministratore, Membro o Visualizzatore. Proprietario non è un ruolo che assegni. Chi possiede lo spazio di lavoro ha il badge **Proprietario** nell'elenco, non ha un ruolo da cambiare e non può abbandonare lo spazio né essere rimosso. Fatturazione, rinomina ed eliminazione dello spazio di lavoro e la promozione ad Amministratore restano al proprietario.

## Inviti

Un invito compare subito in cima all'elenco **Membri**, segnato come **Invito in attesa**, con il ruolo che concede e il tempo che gli resta. Vale {{ fact:members.invitation_expiry_days }} giorni, poi diventa **Invito scaduto**. Il menu della riga offre **Invia di nuovo**, che manda una nuova email e fa ripartire il tempo, e **Revoca**, che lo annulla.

![L'elenco Membri con un indirizzo email invitato segnato come Invito in attesa sopra le persone già entrate](/help-assets/workspace/manage-members-and-roles-1.png)

## Cambia un ruolo o rimuovi qualcuno

Il menu alla fine della riga di un membro offre **Cambia ruolo**, che lo sposta tra Amministratore, Membro e Visualizzatore, e **Rimuovi**, che gli toglie l'accesso. I record che ha creato restano nello spazio di lavoro. Le persone di cui è responsabile in una [sequenza](/it/help/sequences/work-through-the-steps) vanno in pausa finché qualcuno non le riassegna o le interrompe. Cerca nell'elenco per nome o indirizzo email per trovare qualcuno in un elenco lungo.

Un amministratore può spostare membri e visualizzatori tra questi due ruoli e rimuoverli. Solo il proprietario nomina qualcuno Amministratore, cambia il ruolo di un amministratore o rimuove un altro amministratore.

## Abbandona uno spazio di lavoro

Tutti tranne il proprietario possono abbandonarlo. Apri **Impostazioni dello spazio di lavoro**, resta su **Generale** e fai clic su **Abbandona lo spazio di lavoro** nella sezione **Abbandona lo spazio di lavoro** in fondo. Un amministratore può anche usare **Abbandona** nel menu della propria riga in **Membri**. In **Generale**, amministratori, membri e visualizzatori vedono il nome, l'URL e il logo dello spazio di lavoro, ma non possono cambiarli.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Inviti | [Invita il tuo team](/it/help/getting-started/invite-your-team#limiti-e-cosa-non-è-possibile) elenca i limiti per inviarli |
| Proprietario | Non può essere rimosso, non può abbandonare lo spazio e non ha un ruolo da cambiare |
