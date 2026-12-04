---
title: Importer vos données existantes
description: Importez un CSV d'entreprises, de personnes, d'opportunités, de tâches ou de notes. Associez ses colonnes et vérifiez chaque valeur avant tout enregistrement.
order: 4
updated: "2026-12-04"
related: [help/import/prepare-your-csv, help/import/update-existing-records, help/import/fix-import-errors]
source: 8eb0aed117e7
---

Un import ajoute des enregistrements depuis un fichier CSV : {{ fact:import.record_types }}, jusqu'à {{ fact:import.max_rows }} lignes et {{ fact:import.max_file_size }} par fichier. Ouvrez la liste, cliquez sur **Importer / Exporter** puis sur l'import de cette liste, associez ensuite les colonnes et vérifiez chaque valeur avant que le moindre enregistrement soit sauvegardé.

:::who
{{ fact:roles.can.data.import }}
:::

::::steps
1. Ouvrez la liste dans laquelle vous importez : **Entreprises**, **Personnes**, **Opportunités**, **Tâches** ou **Notes**.
2. Cliquez sur **Importer / Exporter**, puis sur **Importer des entreprises**. Le libellé reprend la liste où vous êtes.
3. Déposez votre fichier sur la zone de téléversement ou cliquez sur **Choisir un fichier CSV**, puis sur **Continuer**.
4. À l'étape **Associer**, vérifiez le champ **Associer à** à côté de chaque colonne. Les colonnes dont le nom correspond s'associent toutes seules. Choisissez un autre attribut pour en changer une, ou cliquez sur son **×** pour écarter la colonne. Cliquez sur **Continuer**.
5. À l'étape **Vérifier**, ouvrez chaque colonne. Ses valeurs sont rangées sous **Tous**, **À vérifier**, **Modifiés** et **Ignorés**. Corrigez une valeur sur place ou ignorez-la, puis cliquez sur **Continuer**.
6. Vérifiez combien d'enregistrements seront créés et mis à jour, cliquez sur **Démarrer l'import**, puis sur **Lancer l'import** pour confirmer.
::::

![L'étape Map, avec les colonnes Name, Domain et LinkedIn du fichier associées aux attributs Name, Domains et LinkedIn, et un aperçu des valeurs Ramp et Retool](/help-assets/getting-started/import-your-existing-data-1.png)

À la fin, **Import terminé** indique combien d'enregistrements ont été créés, mis à jour ou ont échoué.

![Import Complete avec 2 créés, 0 mis à jour et 0 échoués, à côté d'un bouton Continue with Rela](/help-assets/getting-started/import-your-existing-data-2.png)

Chaque import reste listé dans **Paramètres de l'espace de travail**, **Historique des imports**, avec ses chiffres.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Fichier | Un seul fichier CSV, jusqu'à {{ fact:import.max_rows }} lignes et {{ fact:import.max_file_size }} |
| Types d'enregistrements | {{ fact:import.record_types }}, un type d'enregistrement par fichier |
| Enregistrements existants | Un import peut mettre à jour les enregistrements que vous avez déjà au lieu d'ajouter des copies. Voir [Mettre à jour des enregistrements par import](/fr/help/import/update-existing-records) |
| Valeurs signalées par l'assistant | [Corriger les erreurs d'import](/fr/help/import/fix-import-errors) liste chacune et sa correction |
| Format des colonnes | [Préparer votre fichier CSV](/fr/help/import/prepare-your-csv) couvre les en-têtes, les dates et les listes |
