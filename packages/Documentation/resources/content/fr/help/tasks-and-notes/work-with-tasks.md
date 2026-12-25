---
title: Créer et assigner une tâche
description: Une tâche suit une relance avec statut, priorité, échéance et assignés. Cliquez sur Créer dans Tâches ou dans l'onglet Tâches d'un enregistrement.
order: 1
updated: "2026-12-25"
related: [help/tasks-and-notes/use-the-task-board, help/tasks-and-notes/take-notes-on-your-records, help/records/restore-deleted-records]
source: 2e77cbf16e09
---

Cliquez sur **Créer** dans **Tâches** ou dans l'onglet **Tâches** d'un enregistrement, saisissez un **Titre**, choisissez un ou plusieurs **Assignés** et cliquez sur **Créer**. Chaque membre que vous ajoutez reçoit une notification dans l'application, sauf s'il l'a désactivée ou s'est ajouté lui-même.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Cliquez sur **Tâches** dans la barre latérale, puis sur **Créer**. Sur la page d'un enregistrement, ouvrez son onglet **Tâches** et cliquez sur **Créer**.
2. Saisissez un **Titre**. C'est le seul champ obligatoire.
3. Renseignez **Statut**, **Priorité** et **Échéance** si la tâche en a besoin.
4. Sous **Assignés**, choisissez un ou plusieurs membres. Sous **Relations**, liez les entreprises, personnes et opportunités concernées par la tâche.
5. Écrivez les détails dans **Description**. Tapez `/` pour ajouter un titre, une liste, une liste de contrôle ou une image.
6. Cliquez sur **Créer**, ou sur **Créer & Ajouter un autre** pour ajouter la suivante.
::::

## Les champs

| Champ | Ce qu'il contient |
|---|---|
| **Titre** | Ce qu'il faut faire. Le seul champ obligatoire |
| **Statut** | À faire, En cours ou Terminé au départ. Ce sont les colonnes du board par défaut |
| **Priorité** | Basse, Moyenne ou Haute au départ |
| **Échéance** | Une date et une heure. Elle détermine le badge de retard, l'ordre dans **Accueil** et le résumé quotidien |
| **Assignés** | Autant de membres de cet espace de travail que nécessaire |
| **Relations** | Les entreprises, personnes et opportunités concernées par la tâche |
| **Description** | Du texte mis en forme, avec des listes de contrôle et des images |

Chaque attribut personnalisé que votre espace de travail ajoute aux tâches apparaît en dessous.

## Modifier, terminer ou supprimer une tâche

Cliquez sur le titre d'une tâche dans la liste pour l'ouvrir, changez ce qu'il faut et cliquez sur **Sauvegarder les modifications**. Pour la terminer, réglez **Statut** sur **Terminé**, faites glisser sa carte vers **Terminé** dans [le board des tâches](/fr/help/tasks-and-notes/use-the-task-board), ou cliquez sur **Marquer comme terminée** à côté d'elle dans **Accueil**. Pour supprimer des tâches, cochez-les dans la liste et choisissez **Plus**, **Supprimer la sélection**. Dans le board, cliquez sur **Supprimer** dans le menu **Actions** d'une carte. Une tâche supprimée peut être [restaurée](/fr/help/records/restore-deleted-records).

## Retrouver vos tâches

- **Accueil** contient un panneau **Tâches** avec jusqu'à {{ fact:tasks.home_max_items }} de vos tâches ouvertes, la plus proche de son échéance en premier. **Tout voir** ouvre la liste filtrée sur les tâches qui vous sont assignées.
- Dans **Tâches**, cliquez sur **Filtrer**, choisissez **Assignés** et **est l'un de**, puis un membre. **Grouper** rassemble les lignes par **Statut** ou **Priorité**.
- La **Recherche globale** de la barre latérale trouve une tâche par son titre. L'onglet **Tâches** d'un enregistrement a son propre champ **Rechercher**.

## Notifications

Ouvrez **Paramètres** depuis le menu de votre avatar, puis **Notifications**.

- **Assignations de tâches** vous prévient quand quelqu'un d'autre vous ajoute à une tâche. La colonne **Application** est activée au départ, et **E-mail** reste désactivée jusqu'à ce que vous l'activiez.
- Le **Résumé quotidien** vous envoie un e-mail vers {{ fact:tasks.digest_hour }} dans votre fuseau horaire, avec vos tâches ouvertes en retard ou à échéance aujourd'hui. Il est activé au départ. Désactivez **Activer le résumé quotidien** pour l'arrêter. Chaque espace de travail envoie le sien, et seulement quand il a quelque chose à lister.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Titre | Obligatoire |
| **Statut** et **Priorité** | Attributs système : vous pouvez renommer et ajouter leurs options dans **Attributs personnalisés**, mais pas les supprimer ni changer leur type |
| **Terminé** | Un statut marque une tâche comme terminée parce qu'il se trouve dans la section **Terminé** de **Statut**. Vous pouvez donc renommer Terminé librement. **Accueil** et le résumé quotidien traitent les tâches dans **Terminé** et **Annulé** comme finies. **Statut** garde au moins un statut terminé : le board, la page des paramètres et Rela, l'assistant IA intégré, refusent de supprimer le dernier ou de le sortir de **Terminé** |
| Tâches d'une [séquence](/fr/help/sequences/work-through-the-steps) | En marquer une comme terminée enregistre son étape comme faite. Quand la séquence se termine ou avance sans elle, la tâche quitte vos listes. Elle n'est pas supprimée |
| Images dans **Description** | PNG, JPEG, GIF ou WebP, jusqu'à {{ fact:editor.max_image_size }} chacune |
| Panneau d'**Accueil** | Affiche jusqu'à {{ fact:tasks.home_max_items }} tâches. **Tout voir** liste le reste |
| Avis d'assignation | Seuls les membres nouvellement ajoutés à une tâche en reçoivent un, et seulement si **Assignations de tâches** est activé pour eux. Personne n'est prévenu à l'approche d'une échéance, sauf par le résumé |
| Résumé quotidien | Envoyé seulement aux membres qui se sont connectés au cours des {{ fact:tasks.digest_active_days }} derniers jours |
| Liens | Une tâche se lie à des entreprises, des personnes et des opportunités. Il n'y a ni sous-tâches ni tâches récurrentes |
| Recherche dans la liste | La liste **Tâches** n'a pas de champ de recherche. Utilisez la **Recherche globale** ou **Filtrer** |
