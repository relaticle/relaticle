---
title: Inviter votre équipe
description: Invitez votre équipe depuis Paramètres de l'espace de travail, Membres. Chaque personne reçoit le même rôle et un lien d'invitation par e-mail.
order: 6
updated: "2026-12-24"
related: [help/workspace/manage-members-and-roles, help/getting-started/create-your-first-company, help/getting-started/find-anything-with-search-and-filters]
source: 9d36257fa00f
---

Une invitation envoie par e-mail un lien, valable {{ fact:members.invitation_expiry_days }} jours, pour rejoindre votre espace de travail. Dans **Paramètres de l'espace de travail**, **Membres**, cliquez sur **Inviter des membres de l'espace de travail**, saisissez jusqu'à {{ fact:members.max_invites }} adresses e-mail, choisissez un rôle sous **Inviter en tant que** et cliquez sur **Envoyer les invitations**.

:::who
{{ fact:roles.can.members.manage }}
:::

::::steps
1. Cliquez sur le nom de votre espace de travail en haut de la barre latérale, puis sur **Paramètres de l'espace de travail** et sur l'onglet **Membres**. **Inviter des membres**, en bas de la barre latérale, ouvre la même fenêtre.
2. Cliquez sur **Inviter des membres de l'espace de travail**.
3. Saisissez les adresses dans **Adresses e-mail**, séparées par une virgule, une espace ou un retour à la ligne.
4. Choisissez un rôle sous **Inviter en tant que**. **Membre** est sélectionné par défaut, et **Comparer les rôles** montre ce que chaque rôle peut faire. Toutes les personnes de cet envoi rejoignent l'espace de travail avec ce rôle.
5. Cliquez sur **Envoyer les invitations**.
::::

![La fenêtre Invite workspace members avec deux adresses dans Email addresses et Member choisi sous Invite as](/help-assets/getting-started/invite-your-team-1.png)

Chaque invitation apparaît ensuite dans la liste **Membres** comme **Invitation en attente**. [Invitations](/fr/help/workspace/manage-members-and-roles#invitations) explique comment la renvoyer ou la révoquer.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Adresses par envoi | {{ fact:members.max_invites }}. Au-delà, l'envoi est refusé avec « Vous pouvez inviter jusqu'à {{ fact:members.max_invites }} membres à la fois. » |
| Invitations par personne | {{ fact:members.invites_per_window }} toutes les {{ fact:members.invite_window_seconds }} secondes, et {{ fact:members.sender_invites_per_hour }} par heure tous espaces de travail confondus. Au-delà, « Trop d'invitations envoyées » apparaît avec le délai d'attente |
| Invitations par espace de travail | {{ fact:members.workspace_invites_per_hour }} par heure et {{ fact:members.workspace_invites_per_day }} par jour, tous expéditeurs confondus |
| Rôle | Un seul rôle pour toutes les adresses d'un envoi. Faites un second envoi pour un autre rôle |
| Inviter un administrateur | {{ fact:roles.can.members.promote_admin }} Un administrateur ne voit que **Membre** et **Lecteur** sous **Inviter en tant que** |
| Expiration | {{ fact:members.invitation_expiry_days }} jours. Ensuite le lien ne fonctionne plus, et **Renvoyer** en envoie un nouveau |
| Invitations répétées | Une adresse qui a une invitation non expirée, ou qui est déjà dans l'espace de travail, est refusée |
| Espace de travail dont la suppression est programmée | Aucune invitation tant que la suppression n'est pas annulée |
| Lien web dans un nom | Aucune invitation tant que le nom de l'espace de travail ou de la personne qui invite contient un lien web. Un simple domaine comme `acme.com` est accepté |
| Mauvaise adresse | Cliquez sur **Révoquer** et envoyez une nouvelle invitation. Un lien révoqué ne permet plus de rejoindre |
| Changer un rôle plus tard | Voir [Gérer les membres et les rôles](/fr/help/workspace/manage-members-and-roles) |
