---
title: Modifier les options d'un attribut de sélection
description: Renommez, réordonnez, colorez, ajoutez ou retirez les choix d'une liste, y compris les étapes et les statuts des tâches, dans ses réglages ou sur le board.
order: 4
updated: "2026-12-11"
related: [help/custom-attributes/add-and-manage-fields, help/getting-started/track-a-deal-through-the-pipeline, help/tasks-and-notes/use-the-task-board]
source: 44ff776c2733
---

Choisissez **Modifier** dans le menu de la ligne de l'attribut, sous **Paramètres de l'espace de travail**, **Attributs personnalisés**, changez ses options et cliquez sur **Sauvegarder les modifications**, et les formulaires, les filtres et les boards utilisent les nouvelles options. Les enregistrements conservent une option renommée, et une option retirée est effacée des enregistrements qui l'utilisaient.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Cliquez sur le nom de votre espace de travail en haut de la barre latérale, puis sur **Paramètres de l'espace de travail** et sur l'onglet **Attributs personnalisés**.
2. Choisissez le type d'enregistrement : **opportunités** pour **Étape**, **tâches** pour **Statut** et **Priorité**.
3. Choisissez **Modifier** dans le menu de la ligne de l'attribut.
4. Modifiez le nom d'une option pour la renommer, ou cliquez sur **Ajouter une option** pour en ajouter une.
5. Faites glisser les flèches au début d'une ligne pour réordonner, ou cliquez sur la corbeille à sa fin pour retirer l'option.
6. Avec **Activer les couleurs des options** activé, choisissez la couleur de chaque option dans la case à côté de son nom.
7. Cliquez sur **Sauvegarder les modifications**.
::::

![Les options de Stage dans le formulaire Edit attribute, chaque étape avec sa poignée, sa case de couleur, son nom et sa corbeille, et Add Option en dessous](/help-assets/custom-attributes/edit-the-options-in-a-select-field-1.png)

Les boards construisent leurs colonnes à partir des options. L'ordre de colonnes fixé sur un board prime sur celui des options, et les colonnes que vous y masquez restent masquées. Renommer Prospection en Nouveau lead renomme cette colonne, et une nouvelle option ajoute une colonne.

## Sections d'un attribut de statut

**Étape** et le **Statut** des tâches sont des attributs de statut. Leurs options sont rangées en quatre sections : **Pas commencé**, **Commencé**, **Terminé** et **Annulé**. La section dit ce que signifie une option, quel que soit son nom. Une tâche dans **Terminé** est finie, et une opportunité dans **Terminé** est gagnée.

Cliquez sur **Ajouter une option** sous une section pour y ajouter une option. Pour la déplacer, cliquez sur les flèches au bout de sa ligne, choisissez la **Section** et cliquez sur **Déplacer**. Une option qui n'est encore dans aucune section apparaît sous **Sans catégorie**, et ses enregistrements comptent comme ouverts jusqu'à ce que vous la déplaciez.

## Modifier les étapes sur le board

Sur le board des opportunités, cliquez sur l'en-tête d'une colonne. Renommez l'étape dans **Nom de la colonne (étape)**, choisissez une couleur ou choisissez **Supprimer la colonne (étape)**. **Ajouter une colonne (étape)** après la dernière colonne en ajoute une. **Réduire la colonne (étape)** et **Masquer la colonne (étape)** changent la disposition du board sans toucher aux options. Le board des tâches propose la même chose avec statut au lieu d'étape.

Avant la suppression, le board indique combien d'enregistrements perdront leur étape, par exemple « 3 opportunités n'auront plus de valeur pour étape. » Ces enregistrements apparaissent dans la colonne **Sans Étape** lorsqu'elle est activée dans les **Paramètres de la vue**.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Noms des options | Doivent différer au sein d'un attribut, sans tenir compte des majuscules |
| Au moins une option | Liste déroulante, Sélection multiple, Boutons radio, Boutons à bascule et Liste de cases à cocher en gardent une. Le board refuse de supprimer la dernière étape, ou la dernière encore visible |
| Section **Terminé** | Un attribut de statut y garde au moins une option. La page des paramètres, le board et Rela, l'assistant IA intégré, refusent de supprimer la dernière ou de l'en sortir. La renommer reste possible |
| Options par attribut | Jusqu'à {{ fact:attributes.max_options }}, sur la page des paramètres, sur le board et dans Rela |
| Retirer une option dans les réglages | L'efface de chaque enregistrement qui l'utilisait, sans annulation |
| Couleurs | Seulement les attributs Liste déroulante, Sélection multiple et Étiquettes avec **Activer les couleurs des options** activé |
