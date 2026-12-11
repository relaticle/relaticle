---
title: Contrôler où apparaît un attribut
description: Chaque attribut actif apparaît dans les formulaires, les fiches, les listes, les exports et Rela. Les paramètres de la vue d'une liste choisissent ses colonnes.
order: 3
updated: "2026-12-06"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: 87474a958c4c
---

Un attribut actif apparaît partout où son type d'enregistrement apparaît : les formulaires de création et de modification, la page de l'enregistrement, la liste, les exports et Rela, l'assistant IA intégré. Aucun réglage de l'attribut ne le masque à l'un de ces endroits.

Pour masquer une colonne, utilisez les **Paramètres de la vue** de la liste. Pour retirer un attribut de partout, choisissez **Désactiver** dans **Paramètres de l'espace de travail**, **Attributs personnalisés**. Ses valeurs sont conservées.

## Choisir les colonnes d'une liste

::::steps
1. Ouvrez la liste, par exemple **Entreprises**.
2. Cliquez sur **Paramètres de la vue** au-dessus.
3. Faites glisser une colonne pour la déplacer, ou ouvrez son menu et choisissez **Masquer de la vue**.
4. Choisissez **Ajouter un attribut à la vue** pour afficher de nouveau un attribut masqué comme colonne.
::::

Tant que vous ne la changez pas, une liste affiche une colonne pour chaque attribut actif. Votre choix de colonnes n'appartient qu'à vous, et une vue enregistrée ouverte le garde. Masquer une colonne ne change que la liste. Le formulaire et la page de l'enregistrement affichent toujours l'attribut.

## Réglages par type

:::who
{{ fact:roles.can.fields.manage }}
:::

Le formulaire d'un attribut dans **Attributs personnalisés** n'affiche que les réglages que son type accepte.

| Réglage | Proposé pour | Effet |
|---|---|---|
| Activer les couleurs des options | Liste déroulante, Sélection multiple, Étiquettes | Donne une couleur à chaque option, visible sur ses badges et, pour une Liste déroulante, sur les colonnes du board |
| Autoriser plusieurs valeurs | E-mail, Numéro de téléphone, Lien, Enregistrement | Permet plusieurs valeurs par enregistrement |
| Nombre maximal de valeurs | E-mail, Numéro de téléphone, Lien | Limite les valeurs d'un enregistrement, jusqu'à 20. Apparaît une fois **Autoriser plusieurs valeurs** activé |
| Unique par type d'enregistrement | Texte, Texte long, Nombre, E-mail, Numéro de téléphone, Lien | Refuse une valeur qu'un autre enregistrement du type possède déjà, avec un message comme `La valeur "DE811569869" est déjà attribuée à un autre enregistrement.` |

La colonne **Proposé pour** liste les types que vous pouvez ajouter. L'attribut intégré **Domaines** des entreprises accepte aussi plusieurs valeurs, et son **Unique par type d'enregistrement** est activé et verrouillé, si bien que deux entreprises ne partagent jamais un domaine.

## Filtres et tri

Filtrer et trier ne demandent aucun réglage. Une liste se filtre par tout attribut sauf Texte long, Éditeur de texte enrichi et Sélecteur de couleur, les anciens attributs chiffrés et les attributs désactivés. Elle se trie par les mêmes attributs, sauf E-mail, Numéro de téléphone, Lien, Sélection multiple, Liste de cases à cocher, Étiquettes, Enregistrement et **Domaines**. [Tout trouver avec la recherche et les filtres](/fr/help/getting-started/find-anything-with-search-and-filters) montre comment.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Portée | Le choix de colonnes dans les **Paramètres de la vue** n'appartient qu'à vous. L'attribut lui-même s'affiche pour tout l'espace de travail |
| Masquer à un seul endroit | Impossible. Désactivez l'attribut pour le retirer des formulaires, des pages d'enregistrement, des listes, des exports et de Rela |
| Attributs obligatoires | Aucun attribut ne peut être rendu obligatoire, donc un enregistrement s'enregistre toujours avec ses attributs vides |
| Chiffrement | Les nouveaux attributs ne sont jamais chiffrés. Un attribut chiffré auparavant le reste, et il ne se filtre ni ne se trie |
