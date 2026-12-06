---
title: Contrôler où apparaît un attribut
description: Chaque attribut actif apparaît dans les formulaires, les pages d'enregistrement, les listes, les exports et Rela. Chaque liste choisit ses colonnes.
order: 3
updated: "2026-12-05"
related: [help/custom-fields/add-and-manage-fields, help/getting-started/find-anything-with-search-and-filters]
---

Un attribut actif apparaît partout où apparaît son type d'enregistrement. Cela
comprend les formulaires de création et de modification, la page de
l'enregistrement, la liste, les exports et Rela. Aucun paramètre de l'attribut
ne le masque à l'un de ces endroits. Pour retirer un attribut de tous ces
endroits, désactivez-le sur la page **Attributs personnalisés**. Ses valeurs
sont conservées.

## Choisir les colonnes d'une liste

Chaque liste choisit ses propres colonnes. Tant que vous ne la modifiez pas, une
liste affiche une colonne pour chaque attribut actif.

1. Ouvrez la liste, par exemple **Entreprises**.
2. Cliquez sur **Paramètres de la vue** dans la barre d'outils.
3. Faites glisser une colonne pour la déplacer, ou ouvrez son menu et choisissez
   **Masquer de la vue**.
4. Choisissez **Ajouter un attribut à la vue** pour réafficher un attribut
   masqué en colonne.

Vos choix de colonnes n'appartiennent qu'à vous, et une vue enregistrée ouverte
les conserve. Masquer une colonne ne change que la liste. Le formulaire et la
page de l'enregistrement affichent toujours l'attribut. Voir
[Tout trouver avec la recherche et les filtres](/fr/help/getting-started/find-anything-with-search-and-filters)
pour les vues enregistrées.

## Filtres et tri

- **Les filtres** ne demandent aucun réglage. Vous pouvez filtrer une liste par
  la plupart des attributs depuis la rangée de filtres au-dessus. Les attributs
  Zone de texte, Éditeur de texte enrichi et Sélecteur de couleur n'ont pas de
  filtre, pas plus qu'un ancien attribut chiffré. Voir
  [Tout trouver avec la recherche et les filtres](/fr/help/getting-started/find-anything-with-search-and-filters).
- **La recherche** ne demande aucun réglage. Rela et le MCP server comparent les
  valeurs des attributs Texte, Zone de texte, E-mail, Numéro de téléphone, Lien,
  Domaine et Sélecteur de couleur. Ils ignorent les attributs de choix,
  d'enregistrement, Éditeur de texte enrichi, nombre, date et devise. La
  recherche de la barre latérale compare les noms et les titres.
- **Le tri** fonctionne sur les colonnes de texte, de nombre, de devise et de
  date. Les colonnes à valeurs multiples et de type contact (e-mails,
  téléphones, liens) ne se trient pas.

## Paramètres selon le type

Le formulaire d'un attribut n'affiche que les paramètres que son type prend en
charge.

| Paramètre | Types | Ce qu'il fait |
|-----------|-------|---------------|
| Activer les couleurs des options | Liste déroulante, Sélection multiple, Saisie de tags | Donne une couleur à chaque option, affichée sous forme de badges dans les listes et sur le board |
| Autoriser plusieurs valeurs | E-mail, Numéro de téléphone, Lien, Domaine, Enregistrement | Permet à un enregistrement de contenir plusieurs valeurs |
| Nombre maximal de valeurs | E-mail, Numéro de téléphone, Lien, Domaine | Plafonne les valeurs d'un enregistrement, jusqu'à 20. Apparaît dès que **Autoriser plusieurs valeurs** est activé |
| Unique par type d'enregistrement | Texte, Zone de texte, Nombre, E-mail, Numéro de téléphone, Lien | Deux enregistrements de ce type ne peuvent pas partager une valeur. C'est ainsi que les domaines et les e-mails évitent les doublons |

Sur les attributs Système, vous ne pouvez pas modifier **Unique par type
d'enregistrement**. Aucun attribut ne peut être rendu obligatoire. Un
enregistrement s'enregistre donc toujours, même si ses attributs sont vides.

Les nouveaux attributs ne sont jamais chiffrés. Un attribut déjà chiffré le
reste, et il ne peut être ni filtré ni trié.
