---
title: Restaurer un enregistrement supprimé
description: Un enregistrement supprimé reste en place jusqu'à sa suppression forcée. Filtrez la liste, cochez-le et cliquez sur Restaurer la sélection.
order: 4
updated: "2026-12-04"
related: [help/records/company-records, help/records/export-your-data, help/records/see-who-changed-a-record]
source: cc0eb4acff9b
---

Une entreprise, une personne, une opportunité, une tâche ou une note supprimée garde ses valeurs et ses liens dans **Enregistrements supprimés** jusqu'à ce que quelqu'un force sa suppression. Ouvrez sa liste, ajoutez le filtre **Enregistrements supprimés** réglé sur **uniquement**, cochez l'enregistrement et cliquez sur **Restaurer la sélection**.

:::who
{{ fact:roles.can.records.delete }}
:::

::::steps
1. Ouvrez la liste du type d'enregistrement dans la barre latérale, comme **Entreprises**. Dans **Opportunités**, choisissez **Toutes les opportunités** dans le sélecteur de vue, et dans **Notes**, **Toutes les notes**, car le board et les cartes n'ont pas de cases à cocher.
2. Cliquez sur **Filtrer** et choisissez **Enregistrements supprimés**, le dernier champ de la liste. Choisissez ensuite **uniquement**. La liste n'affiche plus que les enregistrements supprimés.
3. Cochez l'enregistrement, ou plusieurs.
4. Cliquez sur **Restaurer la sélection** dans la barre en bas de la liste, puis sur **Restaurer**.
::::

L'enregistrement revient dans sa liste avec ses valeurs et ses liens : les personnes et opportunités d'une entreprise, et les tâches et notes qui y étaient liées. Son onglet **Activité** garde l'historique des {{ fact:activity.retention_days }} derniers jours. Pour revenir à la liste normale, cliquez sur **Retirer les enregistrements supprimés** sur la puce du filtre.

## Supprimer un enregistrement

Sur la page d'un enregistrement, cliquez sur le bouton **Actions** (trois points), puis sur **Supprimer l'enregistrement** et **Supprimer**. Dans une liste, cochez les lignes et choisissez **Plus**, **Supprimer la sélection**. Dans les deux cas, l'enregistrement quitte les listes, la recherche et le board, et passe dans **Enregistrements supprimés**.

## Supprimer un enregistrement définitivement

Avec le filtre réglé sur **uniquement**, cochez l'enregistrement, puis choisissez **Plus**, **Forcer la suppression de la sélection** et **Supprimer**. L'enregistrement est retiré définitivement, et il n'existe aucun moyen de le restaurer dans Relaticle. {{ fact:roles.can.records.force_delete }} En cas de doute, [exportez les enregistrements](/fr/help/records/export-your-data) d'abord.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Durée de conservation des enregistrements supprimés | Jusqu'à ce que quelqu'un force leur suppression. Ils n'expirent pas d'eux-mêmes |
| Supprimer tout l'espace de travail | Retire chaque enregistrement, supprimé ou non, {{ fact:deletion.grace_days }} jours après que le propriétaire a supprimé l'espace de travail |
| Domaines et e-mails repris entre-temps | Les domaines d'une entreprise supprimée et les e-mails d'une personne supprimée sont libres pour d'autres enregistrements. Si un autre enregistrement en a pris un, la restauration s'arrête avec « 1 enregistrement n'a pas été restauré » et indique la valeur et qui la détient. Modifiez d'abord cet enregistrement |
| Enregistrements liés | Supprimer une entreprise laisse ses personnes, opportunités, tâches et notes en place. Restaurer l'entreprise les relie à nouveau |
| Suppression forcée | Définitive. Aucune liste, aucun filtre ni aucune restauration ne ramène l'enregistrement |
| Historique | Le journal **Activité** de l'espace de travail garde pendant {{ fact:activity.retention_days }} jours qui a supprimé et restauré un enregistrement, même après une suppression forcée. Voir [Voir qui a modifié un enregistrement](/fr/help/records/see-who-changed-a-record) |
