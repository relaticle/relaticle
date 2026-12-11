---
title: Utiliser le board des tâches
description: Au départ, le board a une colonne par Statut. Glissez la carte d'une tâche vers une autre colonne, ou utilisez Déplacer vers, pour changer son statut.
order: 2
updated: "2026-12-11"
related: [help/tasks-and-notes/work-with-tasks, help/custom-attributes/edit-the-options-in-a-select-field, help/records/restore-deleted-records]
source: 73154267c8e5
---

Le board des tâches commence avec une colonne par **Statut**, et faire glisser une carte vers une autre colonne change le statut de la tâche. Pour l'ouvrir, cliquez sur **Tâches** dans la barre latérale et choisissez **Board** dans le sélecteur de vue.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Cliquez sur **Tâches** dans la barre latérale, ouvrez le sélecteur de vue, qui affiche **Toutes les tâches**, et choisissez **Board**.
2. Faites glisser une carte vers une autre colonne. Ou cliquez sur le bouton **Actions** de la carte (trois points), puis sur **Déplacer vers** et un statut. Le changement est enregistré aussitôt.
3. Pour ajouter une tâche dans un statut, cliquez sur le bouton plus, **Ajouter une tâche**, dans cette colonne. **Créer** dans l'en-tête commence dans la première colonne visible.
4. Pour voir qui s'occupe de quoi, cliquez sur **Paramètres de la vue**, puis sur **Couloirs**, et choisissez **Assigné à**.
::::

![Le board des tâches avec les colonnes To do, In progress et Done, des cartes avec drapeaux de priorité, badges d'échéance et avatars des assignés](/help-assets/tasks-and-notes/use-the-task-board-1.png)

## Lire une carte

Une carte affiche le titre de la tâche, le début de sa description, l'avancement de sa liste de contrôle, un drapeau pour **Priorité**, un badge pour **Échéance** et les avatars des assignés. Le badge de date indique « Échéance aujourd'hui » ou « Échéance demain », affiche une date plus lointaine telle quelle et ajoute « (en retard) » à une date passée. Choisissez ce que montrent les cartes dans **Attributs visibles**, sous **Paramètres de la vue**.

Le menu **Actions** d'une carte propose **Copier l'URL de la tâche**, **Copier l'ID de la tâche**, **Modifier**, **Déplacer vers** et **Supprimer**. Cliquez sur la carte elle-même pour la modifier.

## Couloirs par assigné

Avec **Couloirs** réglé sur **Assigné à**, chaque membre qui a une tâche sur le board reçoit une rangée de colonnes, et les tâches sans personne se trouvent sous **Non assignée**. Faites glisser une carte dans le couloir d'un autre membre pour la lui assigner. Ce membre remplace celui du couloir que la carte a quitté, et les autres assignés de la tâche restent.

## Organiser le board pour vous

Cliquez sur **Filtrer** pour restreindre le board, par exemple aux tâches d'un membre choisi sous **Assignés**. Cliquez sur **Trier** pour ordonner les cartes de chaque colonne. Sans tri, les cartes gardent l'ordre dans lequel vous les avez placées.

Faites glisser un en-tête de colonne vers la gauche ou la droite pour déplacer ce statut. Vous pouvez aussi réordonner les statuts sous **Colonnes visibles**, dans **Paramètres de la vue**, où **Monter** et **Descendre** fonctionnent aussi. Désactivez-y un statut pour masquer sa colonne, ou activez **Sans Statut** pour les tâches qui n'en ont pas. Les boutons au bout de la ligne de filtres sont **Colonnes réduites**, **Colonnes développées**, **Cartes compactes** et **Cartes complètes**.

Cette disposition, vos filtres, votre tri et vos couloirs sont enregistrés pour vous seul. Choisissez **Créer une vue** dans le sélecteur de vue pour la garder comme une vue que vous seul voyez.

**Regroupé par**, dans **Paramètres de la vue**, peut former les colonnes à partir d'un autre attribut à choix, comme **Priorité**. Faire glisser une carte change alors cet attribut. La suite de cette page suppose que le board est regroupé par **Statut**.

## Changer les statuts

Les colonnes sont les options de l'attribut **Statut** des tâches : au départ À faire, En cours et Terminé. Cliquez sur **Ajouter une colonne (statut)** au bout du board pour en ajouter un. Cliquez sur l'en-tête d'une colonne pour la renommer, changer sa couleur, la masquer ou la réduire, ou cliquez sur **Supprimer la colonne (statut)**. **Confettis** dans ce menu lance des confettis sur l'écran de quiconque déplace une carte dans ce statut, pour tout l'espace de travail. Vous pouvez aussi [modifier les options dans Attributs personnalisés](/fr/help/custom-attributes/edit-the-options-in-a-select-field).

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Modifier les statuts | {{ fact:roles.can.fields.manage }} Ajouter, renommer, supprimer, changer la couleur et **Confettis** comptent tous |
| **Terminé** | Vous pouvez le renommer. Tant qu'il est le seul statut de la section **Terminé** de **Statut**, son menu n'a pas **Supprimer la colonne (statut)**, car une tâche a besoin d'un statut qui la marque comme terminée |
| Réordonner à la main | Impossible tant qu'un tri est actif. Faire glisser dans une colonne affiche « Les cartes sont triées par » et le champ. Supprimez d'abord le tri |
| Couloirs | **Aucun couloir** ou **Assigné à**. Une tâche avec deux assignés apparaît dans les deux couloirs |
| Longues colonnes | Les cartes se chargent par pages. Faites défiler une colonne vers le bas pour charger les suivantes. Avec les couloirs, une colonne d'un couloir qui contient plus de cartes se termine par **Afficher** suivi du nombre de cartes restantes, par exemple « Afficher 3 de plus » |
| Votre disposition | L'ordre des colonnes, les colonnes masquées, les filtres, le tri et les couloirs ne valent que pour vous. L'ordre propre de l'attribut **Statut** est le point de départ de chaque membre |
| Supprimer une carte | Déplace la tâche vers **Enregistrements supprimés**. Voir [Restaurer un enregistrement supprimé](/fr/help/records/restore-deleted-records) |
