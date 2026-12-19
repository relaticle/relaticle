---
title: Suivre une opportunité dans le pipeline
description: Une opportunité est une vente en cours. Créez-la depuis Opportunités, puis faites glisser sa carte sur le board Pipeline à mesure que la vente avance.
order: 3
updated: "2026-12-04"
related: [help/getting-started/add-your-first-person, help/records/opportunity-records, help/custom-attributes/edit-the-options-in-a-select-field]
source: e61d1c2c04d8
---

Une opportunité est une vente en cours, affichée sous forme de carte dans la colonne de son étape sur le board **Pipeline**, sous **Opportunités**. Quand la vente avance, faites glisser la carte dans la colonne suivante, et la nouvelle étape est enregistrée dès que vous la déposez.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Cliquez sur **Opportunités** dans la barre latérale. La page s'ouvre sur **Pipeline**, le board.
2. Cliquez sur **Créer**.
3. Saisissez un nom dans **Nom**. Choisissez une **Entreprise** et un **Interlocuteur**, et renseignez **Montant** et **Date de clôture** si vous les connaissez. **Étape** commence à la première étape.
4. Cliquez sur **Créer**. La carte apparaît dans la colonne de son étape.
5. Quand la vente avance, faites glisser la carte dans la colonne suivante. Chaque colonne indique combien de cartes elle contient.
::::

![Le board Pipeline avec des opportunités pour Airbnb, Stripe, Notion, Linear, Apple et Vercel dans les colonnes Prospecting, Qualification et Needs Analysis](/help-assets/getting-started/track-a-deal-through-the-pipeline-1.png)

## Changer l'étape depuis l'enregistrement

Ouvrez l'opportunité, cliquez sur **Modifier**, choisissez une nouvelle **Étape** et cliquez sur **Sauvegarder les modifications**. L'**Activité** de l'enregistrement montre qui a changé l'étape et quand, quel que soit l'endroit où le changement a été fait.

## Organiser le board

Cliquez sur **Paramètres de la vue** en haut du board. Sous **Colonnes visibles**, désactivez une étape pour masquer sa colonne, ou activez **Afficher Sans Étape** pour ajouter une colonne des opportunités sans étape. **Regroupé par** construit les colonnes à partir d'un autre attribut à choix unique au lieu de **Étape**.

## Renommer ou ajouter des étapes

**Étape** est un attribut de sélection : ses options sont les étapes. Cliquez sur le nom de votre espace de travail en haut de la barre latérale, puis sur **Paramètres de l'espace de travail**, **Attributs personnalisés** et **Opportunités**, et choisissez **Modifier** dans le menu de la ligne **Étape**. Vous pouvez y renommer, recolorer, réordonner ou ajouter les étapes, comme l'explique [Modifier les options d'un attribut de sélection](/fr/help/custom-attributes/edit-the-options-in-a-select-field).

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Obligatoire | Seulement **Nom** |
| Étapes de départ | Prospection, Qualification, Analyse des besoins, Proposition de valeur, Id. des décideurs, Analyse de la perception, Proposition/Devis, Négociation/Révision, Gagnée et Perdue. Un espace de travail configuré pour la réussite client, le recrutement, la levée de fonds ou l'investissement commence avec des étapes adaptées à ce travail |
| Étape | Une étape par opportunité |
| Supprimer **Étape** | **Étape** est un attribut **Système** : vous pouvez le modifier mais pas le supprimer |
