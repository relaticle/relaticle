---
title: Exporter vos données
description: Téléchargez n'importe quel type d'enregistrement en CSV ou Excel. Listes complètes ou lignes choisies, attributs personnalisés inclus.
order: 5
updated: "2026-11-12"
related: [help/import/update-existing-records, help/import/prepare-your-csv]
source: bdf5f1086c92
---

Chaque type d'enregistrement (entreprises, personnes, opportunités, tâches et
notes) peut être exporté en CSV ou Excel. Les exports incluent les ID
d'enregistrement et chaque attribut personnalisé, ce qui fait d'un export le
modèle de départ idéal pour une
[mise à jour en masse par import](/fr/help/import/update-existing-records).

## Exporter une liste

1. Ouvrez la liste du type d'enregistrement.
2. Cliquez sur **Importer / Exporter**, puis sur **Exporter**.
3. Choisissez les colonnes et le format.

Sur un board d'opportunités ou de tâches, le même bouton exporte tous les enregistrements que les filtres retiennent. Cela inclut les enregistrements des colonnes masquées et ceux sans valeur.

Pour n'exporter que certains enregistrements, cochez d'abord leurs lignes et
cliquez sur le bouton d'export dans la barre en bas de la liste.

## Ce que vous obtenez

L'export s'exécute en arrière-plan. Quand il se termine, une notification
apparaît avec un lien **Télécharger .csv** (ou **.xlsx**). Le fichier contient
l'ID de chaque enregistrement, ses champs de base, l'espace de travail, qui l'a
créé et comment, les horodatages, et une colonne par attribut personnalisé. Les
exports d'entreprises incluent aussi le responsable et le nombre de personnes et
d'opportunités liées.

## L'export comme sauvegarde

Les suppressions normales sont [restaurables](/fr/help/records/restore-deleted-records)
mais les suppressions définitives ne le sont pas : faites donc un export avant
tout grand nettoyage. C'est le bouton d'annulation le moins cher que vous
trouverez.
