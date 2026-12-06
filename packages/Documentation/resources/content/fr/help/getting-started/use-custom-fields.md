---
title: Utiliser des attributs personnalisés
description: Un attribut personnalisé garde une valeur sans place prévue, comme l'origine d'un lead. Ajoutez-le dans les paramètres, sous Attributs personnalisés.
order: 5
updated: "2026-12-06"
related: [help/custom-fields/add-and-manage-fields, help/custom-fields/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: ecc896cf2b74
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

![L'onglet Custom attributes des opportunités, avec Amount, Close Date et Stage marqués System, et un attribut Lead Source de type Select](/help-assets/getting-started/use-custom-fields-1.png)

L'attribut apparaît aussitôt dans les formulaires, les pages et les listes de ce type d'enregistrement.

![Le formulaire Create Opportunity avec le nouvel attribut Lead Source juste sous Stage](/help-assets/getting-started/use-custom-fields-2.png)

## Réglages

Un attribut ne propose que les réglages que son type accepte : **Activer les couleurs des options** sur Liste déroulante, Sélection multiple et Étiquettes, **Autoriser plusieurs valeurs** sur E-mail, Numéro de téléphone, Lien et Enregistrement, et **Unique par type d'enregistrement** sur la plupart des types texte, nombre et contact. Aucun réglage ne masque un attribut. Les **Paramètres de la vue** de chaque liste choisissent ses colonnes. [Contrôler où apparaît un attribut](/fr/help/custom-fields/control-where-a-field-appears) explique les deux.

## Attributs système

Un badge **Système** marque **E-mails** sur les personnes, **Domaines** sur les entreprises, **Montant**, **Date de clôture** et **Étape** sur les opportunités, **Statut** et **Priorité** sur les tâches, et **Contenu** sur les notes. Le menu de leur ligne ne propose que **Modifier**, où vous pouvez changer leurs réglages et les options d'une sélection comme **Étape**. Vous ne pouvez ni les renommer, ni les désactiver, ni les supprimer.

Tout autre attribut propose aussi **Désactiver**, et vous pouvez le renommer. C'est aussi le cas des attributs fournis avec Relaticle, comme **Poste**, **Numéro de téléphone** et **LinkedIn** sur les personnes et **ICP** sur les entreprises.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Noms | Jusqu'à {{ fact:attributes.max_name_length }} caractères, uniques au sein d'un type d'enregistrement. Un nom déjà utilisé est refusé avec « La valeur du champ nom est déjà utilisée. » |
| Types à choix | Il leur faut au moins une option avant que **Créer** les enregistre |
| Filtrage | Tout attribut peut être filtré, sauf Texte long, Éditeur de texte enrichi et Sélecteur de couleur, les anciens attributs chiffrés et ceux désactivés |
| Retrait | Désactivez d'abord l'attribut. **Supprimer** n'apparaît qu'une fois désactivé, et efface chaque valeur enregistrée. Voir [Ajouter, modifier, désactiver, supprimer](/fr/help/custom-fields/add-and-manage-fields) |
| Types | [Types d'attributs disponibles](/fr/help/custom-fields/field-types-you-can-add) les liste tous |
