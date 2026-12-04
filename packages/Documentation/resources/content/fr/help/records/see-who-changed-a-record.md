---
title: Voir qui a modifié un enregistrement
description: L'onglet Activité dit qui a modifié un enregistrement et quand. Propriétaires et administrateurs voient tout sous Paramètres de l'espace de travail, Activité.
order: 6
updated: "2026-12-04"
related: [help/records/company-records, help/records/restore-deleted-records, help/records/export-your-data]
source: 54d3cccee705
---

Ouvrez l'entreprise, la personne ou l'opportunité et cliquez sur son onglet **Activité**, qui liste qui l'a créée, modifiée et quand sur les {{ fact:activity.retention_days }} derniers jours, avec l'ancienne et la nouvelle valeur de chaque attribut. Propriétaires et administrateurs cherchent dans tous les enregistrements à la fois, tâches et notes comprises, sous **Paramètres de l'espace de travail**, **Activité**.

::::steps
1. Ouvrez l'enregistrement depuis **Entreprises**, **Personnes** ou **Opportunités**.
2. Cliquez sur l'onglet **Activité**, ou sur **Tout voir** à côté de **Activité** dans **Aperçu**.
3. Trouvez l'entrée, comme « Pedro Pro a modifié 2 attributs », et cliquez dessus pour voir l'ancienne et la nouvelle valeur de chaque attribut.
::::

L'onglet montre aussi les notes et tâches ajoutées à l'enregistrement. Les modifications de chaque membre y apparaissent, faites dans l'application, par import, via l'API, via le MCP server ou par Rela, l'assistant IA intégré.

## Tout l'espace de travail à la fois

:::who
{{ fact:roles.can.activity.view }}
:::

Cliquez sur le nom de votre espace de travail en haut de la barre latérale, puis sur **Paramètres de l'espace de travail** et **Activité**. Chaque ligne affiche **Quand**, **Qui**, **Source**, **Action**, **Type**, **Enregistrement** et **Modifications**, et **Voir toutes les modifications** ouvre la liste complète d'une même sauvegarde.

- **Rechercher par nom d'enregistrement** trouve les lignes d'un enregistrement par son nom.
- **Filtrer** restreint le journal par **Action** (Créé, Mis à jour, Supprimé, Restauré, Importé, Échec de l'import), **Type**, **Qui**, **Source**, et une période avec **Du** et **Au**.

Après une suppression forcée, la page de l'enregistrement disparaît, mais ses lignes restent ici sous le nom qu'il portait, et vous voyez toujours qui l'a supprimé. Chaque import apparaît sur une seule ligne, avec le nombre d'enregistrements créés, mis à jour ou en échec.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Durée de conservation de l'historique | {{ fact:activity.retention_days }} jours. Les entrées plus anciennes sont retirées chaque jour |
| Tâches et notes | Aucun onglet **Activité** propre. Leurs modifications apparaissent sous **Paramètres de l'espace de travail**, **Activité** |
| Membres et lecteurs | Voient l'onglet **Activité** d'un enregistrement, mais pas le journal de l'espace de travail |
| Annuler | Le journal montre une modification mais ne peut pas l'annuler. Modifiez l'enregistrement en sens inverse, ou [restaurez-le](/fr/help/records/restore-deleted-records) s'il a été supprimé |
| Export | L'historique ne fait pas partie d'un [export](/fr/help/records/export-your-data) |
