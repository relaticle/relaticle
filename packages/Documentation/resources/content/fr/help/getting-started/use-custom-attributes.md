---
title: Utiliser des attributs personnalisés
description: Un attribut personnalisé garde une valeur sans place prévue, comme l'origine d'un lead. Ajoutez-le dans les paramètres, sous Attributs personnalisés.
order: 5
updated: "2026-12-06"
related: [help/custom-attributes/add-and-manage-fields, help/custom-attributes/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: 37f90361282a
---

Un attribut personnalisé garde une valeur pour laquelle Relaticle n'a pas de place prévue, comme l'origine d'un lead, et il apparaît dans les formulaires de ce type d'enregistrement dès que vous l'enregistrez. Ouvrez **Paramètres de l'espace de travail**, **Attributs personnalisés**, choisissez le type d'enregistrement, cliquez sur **Ajouter un attribut**, choisissez un **Type**, saisissez un **Nom** et cliquez sur **Créer**.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Cliquez sur le nom de votre espace de travail en haut de la barre latérale, puis sur **Paramètres de l'espace de travail** et sur l'onglet **Attributs personnalisés**.
2. Choisissez le type d'enregistrement à gauche : **opportunités**, **personnes**, **entreprises**, **notes** ou **tâches**.
3. Cliquez sur **Ajouter un attribut**.
4. Choisissez un **Type**, comme Texte, Nombre, Devise, Date, Liste déroulante ou Lien, et saisissez un **Nom**.
5. Pour Liste déroulante et les autres types à choix, cliquez sur **Ajouter une option** une fois par choix et nommez-le.
6. Cliquez sur **Créer**.
::::

![L'onglet Custom attributes des opportunités, avec Amount, Close Date et Stage marqués System, et un attribut Lead Source de type Select](/help-assets/getting-started/use-custom-attributes-1.png)

L'attribut apparaît aussitôt dans les formulaires, les pages et les listes de ce type d'enregistrement.

![Le formulaire Create Opportunity avec le nouvel attribut Lead Source juste sous Stage](/help-assets/getting-started/use-custom-attributes-2.png)

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Noms | Jusqu'à {{ fact:attributes.max_name_length }} caractères, uniques au sein d'un type d'enregistrement. Un nom déjà utilisé est refusé avec « La valeur du champ nom est déjà utilisée. » |
| Types à choix | Il leur faut au moins une option avant que **Créer** les enregistre |
| Filtrage | Tout attribut peut être filtré, sauf Texte long, Éditeur de texte enrichi et Sélecteur de couleur, les anciens attributs chiffrés et ceux désactivés |
| Retrait | Désactivez d'abord l'attribut. **Supprimer** n'apparaît qu'une fois désactivé, et efface chaque valeur enregistrée. Voir [Ajouter, modifier, désactiver, supprimer](/fr/help/custom-attributes/add-and-manage-fields) |
| Réglages | Chaque type propose les siens. [Contrôler où apparaît un attribut](/fr/help/custom-attributes/control-where-a-field-appears) les liste |
| Attributs système | Impossible à retirer. [Ajouter, modifier, désactiver, supprimer](/fr/help/custom-attributes/add-and-manage-fields#attributs-système) les liste |
| Types | [Types d'attributs disponibles](/fr/help/custom-attributes/field-types-you-can-add) les liste tous |
