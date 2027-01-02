---
title: Gérer les membres et les rôles
description: Propriétaire et administrateurs gèrent invitations, rôles et retraits dans l'onglet Membres. Hors propriétaire, chacun est Administrateur, Membre ou Lecteur.
order: 1
updated: "2026-12-25"
related: [help/getting-started/invite-your-team, help/workspace/rename-or-delete-your-workspace]
source: 259e5e6069e6
---

Le propriétaire et les administrateurs invitent des membres, changent les rôles et retirent des membres dans l'onglet **Membres** des **Paramètres de l'espace de travail**, avec jusqu'à {{ fact:members.max_invites }} adresses e-mail à la fois. Seul le propriétaire peut nommer quelqu'un administrateur, changer le rôle d'un administrateur ou retirer un autre administrateur.

:::who
{{ fact:roles.can.members.manage }}
:::

Pour inviter des personnes, suivez les étapes d'[Inviter votre équipe](/fr/help/getting-started/invite-your-team).

## Les quatre rôles

{{ fact:roles.matrix }}

Hors propriétaire, chacun a un seul rôle : Administrateur, Membre ou Lecteur. Le propriétaire n'est pas un rôle que vous attribuez. Il porte le badge **Propriétaire** dans la liste, n'a pas de rôle à changer, et ne peut ni quitter l'espace de travail ni en être retiré. La facturation, le renommage et la suppression de l'espace de travail, et la nomination des administrateurs sont réservés au propriétaire.

## Invitations

Une invitation apparaît aussitôt en haut de la liste **Membres**, marquée **Invitation en attente**, avec le rôle qu'elle donne et le temps qui lui reste. Elle est valable {{ fact:members.invitation_expiry_days }} jours, puis affiche **Invitation expirée**. Le menu de la ligne propose **Renvoyer**, qui envoie un nouvel e-mail et fait repartir son délai de validité, et **Révoquer**, qui l'annule.

![La liste Membres avec une adresse invitée marquée comme invitation en attente au-dessus des personnes déjà inscrites](/help-assets/workspace/manage-members-and-roles-1.png)

## Changer un rôle ou retirer quelqu'un

Le menu au bout de la ligne d'un membre propose **Changer le rôle**, qui le fait passer entre Administrateur, Membre et Lecteur, et **Retirer**, qui lui retire l'accès. Les enregistrements qu'il a créés restent dans l'espace de travail. Les personnes dont il est responsable dans une [séquence](/fr/help/sequences/work-through-the-steps) sont mises en pause jusqu'à ce que quelqu'un les réattribue ou les arrête. Recherchez dans la liste par nom ou adresse e-mail pour trouver quelqu'un rapidement.

Un administrateur peut faire passer les membres et les lecteurs d'un de ces deux rôles à l'autre et les retirer. Seul le propriétaire nomme quelqu'un administrateur, change le rôle d'un administrateur ou retire un autre administrateur.

## Quitter un espace de travail

Tout le monde sauf le propriétaire peut quitter l'espace. Ouvrez **Paramètres de l'espace de travail**, restez sur **Général** et cliquez sur **Quitter l'espace de travail** dans la section **Quitter l'espace de travail** en bas. Un administrateur peut aussi utiliser **Quitter** dans le menu de sa propre ligne sous **Membres**. Sur **Général**, les administrateurs, membres et lecteurs voient le nom, l'URL et le logo de l'espace sans pouvoir les modifier.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Invitations | [Inviter votre équipe](/fr/help/getting-started/invite-your-team#limites-et-ce-qui-nest-pas-possible) liste les limites d'envoi |
| Propriétaire | Ne peut pas être retiré, ne peut pas quitter l'espace et n'a pas de rôle à changer |
