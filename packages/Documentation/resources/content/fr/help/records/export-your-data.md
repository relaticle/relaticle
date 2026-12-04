---
title: Exporter vos enregistrements en CSV ou Excel
description: Exportez entreprises, personnes, opportunités, tâches ou notes. Le fichier suit vos filtres et arrive en CSV et Excel dans votre boîte de réception.
order: 5
updated: "2026-12-04"
related: [help/import/update-existing-records, help/import/prepare-your-csv, help/records/restore-deleted-records]
source: 6588d3f94d66
---

Un export télécharge les enregistrements d'une liste en fichier CSV et en fichier Excel, avec les colonnes choisies et seulement les enregistrements que vos filtres affichent. Ouvrez la liste, cliquez sur **Importer / Exporter**, sur l'export de cette liste, comme **Exporter des entreprises**, puis sur **Exporter**, et téléchargez le fichier depuis votre boîte de réception.

:::who
{{ fact:roles.can.data.export }}
:::

::::steps
1. Ouvrez la liste dans la barre latérale : **Entreprises**, **Personnes**, **Opportunités**, **Tâches** ou **Notes**. Ajoutez d'abord un filtre avec **Filtrer** si vous ne voulez que certains enregistrements.
2. Cliquez sur **Importer / Exporter**, puis sur **Exporter des entreprises** (ou **Exporter des personnes**, **Exporter des opportunités**, **Exporter des tâches**, **Exporter des notes**).
3. Sous **Colonnes**, désactivez les colonnes dont vous ne voulez pas, ou renommez leur en-tête. **Désélectionner tout** désactive toutes les colonnes.
4. Cliquez sur **Exporter**. Un avis indique combien de lignes l'export contiendra.
5. Une fois terminé, le bouton de la boîte de réception à côté du champ de recherche contient **Exportation terminée** avec deux liens. Cliquez sur **Télécharger .csv** ou **Télécharger .xlsx**.
::::

Pour n'exporter que certains enregistrements, cochez leurs lignes dans la liste (dans **Opportunités**, choisissez d'abord **Toutes les opportunités** dans le sélecteur de vue, et dans **Notes**, **Toutes les notes**) et cliquez sur **Exporter des entreprises** (ou l'export de cette liste) dans la barre qui apparaît en bas.

## Ce que contient le fichier

Un export commence par l'**ID** de chaque enregistrement, sauf si vous désactivez cette colonne. Gardez-la quand le fichier sert de point de départ pour [mettre à jour des enregistrements par import](/fr/help/import/update-existing-records). Viennent ensuite ses champs intégrés, qui l'a créé et comment (**Source de création**), quand il a été créé et mis à jour pour la dernière fois, et une colonne par attribut personnalisé. Les dates et heures sont dans votre propre fuseau horaire, que l'en-tête indique, comme dans « Créé le (Europe/Berlin) ».

| Type d'enregistrement | Contient aussi |
|---|---|
| Entreprises | Responsable, nombre de personnes, nombre d'opportunités |
| Personnes | Entreprise, date de suppression |
| Opportunités | Entreprise, **Interlocuteur**, nombre de notes et de tâches |
| Tâches | Titre |
| Notes | Titre, date de suppression |

Sur le board **Pipeline** et le board des tâches, l'export contient chaque enregistrement qui correspond aux filtres, y compris ceux des colonnes masquées et ceux sans étape ni statut.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Qui peut télécharger | Seule la personne qui a lancé l'export, tant qu'elle reste membre de son espace de travail |
| Une liste par export | Chaque export contient un seul type d'enregistrement. Exportez chaque liste pour les avoir tous |
| Enregistrements supprimés | Inclus seulement quand le filtre **Enregistrements supprimés** de la liste les inclut |
| Activité | L'historique des modifications ne fait partie d'aucun export |
| Retour dans Relaticle | Un export n'est pas une sauvegarde qui se restaure seule. Récupérez des enregistrements avec un [import](/fr/help/import/update-existing-records) |
