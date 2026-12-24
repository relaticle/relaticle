---
title: Invita il tuo team
description: Invita il tuo team per email da Impostazioni dello spazio di lavoro, Membri. Ogni gruppo di inviti ha un solo ruolo e ognuno riceve un link per entrare.
order: 6
updated: "2026-12-24"
related: [help/workspace/manage-members-and-roles, help/getting-started/create-your-first-company, help/getting-started/find-anything-with-search-and-filters]
source: 9d36257fa00f
---

Un invito manda a qualcuno per email un link, valido {{ fact:members.invitation_expiry_days }} giorni, per entrare nel tuo spazio di lavoro. In **Impostazioni dello spazio di lavoro**, **Membri**, fai clic su **Invita membri nello spazio di lavoro**, inserisci fino a {{ fact:members.max_invites }} indirizzi email, scegli un ruolo in **Invita come** e fai clic su **Invia inviti**.

:::who
{{ fact:roles.can.members.manage }}
:::

::::steps
1. Fai clic sul nome del tuo spazio di lavoro in cima alla barra laterale, poi su **Impostazioni dello spazio di lavoro** e sulla scheda **Membri**. Anche **Invita i colleghi**, in fondo alla barra laterale, apre la stessa finestra.
2. Fai clic su **Invita membri nello spazio di lavoro**.
3. Scrivi gli indirizzi in **Indirizzi email**, separati da una virgola, uno spazio o un a capo.
4. Scegli un ruolo in **Invita come**. Il valore iniziale è **Membro**, e **Confronta i ruoli** mostra cosa può fare ogni ruolo. Tutti gli invitati di questo gruppo entrano con quel ruolo.
5. Fai clic su **Invia inviti**.
::::

![La finestra Invite workspace members con due indirizzi in Email addresses e Member scelto in Invite as](/help-assets/getting-started/invite-your-team-1.png)

Ogni invito compare poi nell'elenco **Membri** come **Invito in attesa**. [Inviti](/it/help/workspace/manage-members-and-roles#inviti) spiega come inviarne di nuovo uno o revocarlo.

## Limiti e cosa non è possibile

| Limite | Dettaglio |
|---|---|
| Indirizzi per gruppo | {{ fact:members.max_invites }}. Oltre questo numero l'invio viene rifiutato con "Puoi invitare fino a {{ fact:members.max_invites }} persone alla volta." |
| Inviti per mittente | {{ fact:members.invites_per_window }} ogni {{ fact:members.invite_window_seconds }} secondi e {{ fact:members.sender_invites_per_hour }} all'ora su tutti gli spazi di lavoro. Oltre compare "Troppi inviti inviati" con il tempo da attendere |
| Inviti per spazio di lavoro | {{ fact:members.workspace_invites_per_hour }} all'ora e {{ fact:members.workspace_invites_per_day }} al giorno, da tutti i mittenti insieme |
| Ruolo | Un solo ruolo per tutti gli indirizzi di un gruppo. Per un altro ruolo, invia un secondo gruppo |
| Invitare un amministratore | {{ fact:roles.can.members.promote_admin }} Un amministratore vede solo **Membro** e **Visualizzatore** in **Invita come** |
| Scadenza | {{ fact:members.invitation_expiry_days }} giorni. Dopo il link non funziona più, e **Invia di nuovo** ne manda uno nuovo |
| Inviti ripetuti | Un indirizzo con un invito non ancora scaduto, o già nello spazio di lavoro, viene rifiutato |
| Spazio di lavoro in attesa di eliminazione | Nessun invito finché l'eliminazione non viene annullata |
| Link web in un nome | Nessun invito finché il nome dello spazio di lavoro o di chi invita contiene un link web. Un semplice dominio come `acme.com` va bene |
| Indirizzo sbagliato | Fai clic su **Revoca** e invia un nuovo invito. Con un link revocato non si può entrare |
| Cambiare ruolo in seguito | Vedi [Gestisci membri e ruoli](/it/help/workspace/manage-members-and-roles) |
