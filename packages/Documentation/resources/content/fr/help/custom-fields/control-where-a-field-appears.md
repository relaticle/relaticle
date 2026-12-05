---
title: Contrôler où apparaît un attribut
description: Visible dans la liste en fait une colonne possible et Visible dans la vue détaillée l'affiche. Masqué par défaut, affichable cache la colonne jusqu'à l'ajout.
order: 3
updated: "2026-12-05"
related: [help/custom-fields/add-and-manage-fields, help/custom-fields/field-types-you-can-add, help/getting-started/find-anything-with-search-and-filters]
source: 8f871c7894b0
---

**Visible dans la liste** rend un attribut disponible comme colonne de liste, et **Visible dans la vue détaillée** l'affiche sur la page de l'enregistrement. Les deux sont activés au départ, et **Modifier** dans le menu de la ligne de l'attribut, sous **Paramètres de l'espace de travail**, **Attributs personnalisés**, les change pour tout l'espace de travail.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Cliquez sur le nom de votre espace de travail en haut de la barre latérale, puis sur **Paramètres de l'espace de travail** et sur l'onglet **Attributs personnalisés**.
2. Choisissez le type d'enregistrement à gauche.
3. Choisissez **Modifier** dans le menu de la ligne de l'attribut.
4. Changez les interrupteurs sous **Paramètres**, puis cliquez sur **Soumettre**.
::::

![Les interrupteurs Settings d'un attribut texte dans le formulaire Edit attribute : Visible in List, Visible in View, Toggleable Hidden, Encrypted et Unique Per Entity Type](/help-assets/custom-fields/control-where-a-field-appears-1.png)

Un attribut dont les deux réglages de visibilité sont désactivés apparaît quand même dans les formulaires de création et de modification. Servez-vous-en pour les valeurs que vous saisissez mais lisez rarement.

## Ce que fait chaque réglage

| Réglage | Proposé pour | Effet |
|---|---|---|
| Visible dans la liste | Tous les types | Rend l'attribut disponible comme colonne de liste. Elle s'affiche sauf si **Masqué par défaut, affichable** est activé ou si une vue la masque |
| Visible dans la vue détaillée | Tous les types | Affiche l'attribut sur la page de l'enregistrement et dans les détails d'un enregistrement que montre Rela, l'assistant IA intégré |
| Masqué par défaut, affichable | Attributs avec **Visible dans la liste** activé | Garde la colonne hors de la liste jusqu'à ce que quelqu'un l'ajoute depuis **Paramètres de la vue**, **Ajouter un attribut à la vue** |
| Unique par type d'enregistrement | Texte, Zone de texte, Nombre, E-mail, Numéro de téléphone, Lien | Refuse une valeur qu'un autre enregistrement du type possède déjà, avec un message comme `La valeur "DE811569869" est déjà attribuée à un autre enregistrement.` |
| Chiffré | Texte, Numéro de téléphone, Liste déroulante | Stocke les valeurs chiffrées. Activez-le à l'ajout de l'attribut, car l'interrupteur est verrouillé après l'enregistrement |
| Autoriser plusieurs valeurs | E-mail, Numéro de téléphone, Lien, Enregistrement | Permet plusieurs valeurs par enregistrement. Pour E-mail, Numéro de téléphone et Lien, **Nombre maximal de valeurs** fixe combien |
| Activer les couleurs des options | Liste déroulante, Saisie de tags | Donne une couleur à chaque option, visible sur ses badges et, pour une Liste déroulante, sur les colonnes du board |

La colonne **Proposé pour** liste les types que vous pouvez ajouter. L'attribut intégré **Domaines** des entreprises a aussi **Autoriser plusieurs valeurs**, et **Unique par type d'enregistrement** activé et verrouillé, si bien que deux entreprises ne partagent jamais un domaine.

## Filtres et tri

Filtrer et trier ne demandent aucun réglage. Une liste se filtre par tout attribut sauf Zone de texte, Éditeur de texte enrichi et Sélecteur de couleur, les attributs chiffrés et les attributs archivés. Elle se trie par les mêmes attributs, sauf E-mail, Numéro de téléphone, Lien, Sélection multiple, Liste de cases à cocher, Saisie de tags, Enregistrement et **Domaines**. [Tout trouver avec la recherche et les filtres](/fr/help/getting-started/find-anything-with-search-and-filters) montre comment.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Portée | Les réglages valent pour tout l'espace de travail. Les **Paramètres de la vue** d'une vue peuvent encore ajouter ou masquer une colonne |
| **Chiffré** | Ne s'active ni ne se désactive après l'enregistrement de l'attribut. Les attributs chiffrés ne se filtrent ni ne se trient |
| Masquer des formulaires | Impossible. Chaque attribut actif apparaît dans les formulaires de création et de modification. Désactivez-le pour l'en retirer |
