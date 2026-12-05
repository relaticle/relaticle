---
title: Modifier les options d'un attribut de sélection
description: Renommez, réordonnez, colorez, ajoutez ou retirez les choix d'une liste, y compris les étapes et les statuts des tâches, dans ses réglages ou sur le board.
order: 4
updated: "2026-12-05"
related: [help/custom-fields/add-and-manage-fields, help/getting-started/track-a-deal-through-the-pipeline, help/tasks-and-notes/use-the-task-board]
source: e339a53daf88
---

Choisissez **Modifier** dans le menu de la ligne de l'attribut, sous **Paramètres de l'espace de travail**, **Attributs personnalisés**, changez ses options et cliquez sur **Soumettre**, et les formulaires, les filtres et les boards utilisent les nouvelles options. Les enregistrements conservent une option renommée, tandis que ceux qui utilisaient une option retirée n'affichent plus de valeur.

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
7. Cliquez sur **Soumettre**.
::::

![Les options de Stage dans le formulaire Edit attribute, chaque étape avec sa poignée, sa case de couleur, son nom et sa corbeille, et Add Option en dessous](/help-assets/custom-fields/edit-the-options-in-a-select-field-1.png)

Les boards construisent leurs colonnes à partir des options. L'ordre de colonnes fixé sur un board prime sur celui des options, et les colonnes que vous y masquez restent masquées. Renommer Prospection en Nouveau lead renomme cette colonne, et une nouvelle option ajoute une colonne.

## Modifier les étapes sur le board

Sur le board des opportunités, cliquez sur l'en-tête d'une colonne. Renommez l'étape dans **Nom de la colonne (étape)**, choisissez une couleur ou choisissez **Supprimer la colonne (étape)**. **Ajouter une colonne (étape)** après la dernière colonne en ajoute une. **Réduire la colonne (étape)** et **Masquer la colonne (étape)** changent la disposition du board sans toucher aux options. Le board des tâches propose la même chose avec statut au lieu d'étape.

Avant la suppression, le board indique combien d'enregistrements perdront leur étape, par exemple « 3 opportunités n'auront plus de valeur pour étape. » Ces enregistrements apparaissent dans la colonne **Sans Étape** lorsqu'elle est activée dans les **Paramètres de la vue**.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Noms des options | Doivent différer au sein d'un attribut, sans tenir compte des majuscules |
| Au moins une option | Liste déroulante, Sélection multiple, Boutons radio, Boutons à bascule et Liste de cases à cocher en gardent une. Le board refuse de supprimer la dernière étape, ou la dernière encore visible |
| Le statut terminé | Le board et Rela, l'assistant IA intégré, refusent de renommer ou de retirer le statut qui marque une tâche comme terminée. **Modifier** sous **Attributs personnalisés** ne le refuse pas, alors gardez-y le nom Terminé |
| Options par attribut | **Créer un attribut**, le board et Rela s'arrêtent à {{ fact:attributes.max_options }}. **Modifier** sous **Attributs personnalisés** n'a pas de plafond |
| Retirer une option dans les réglages | Les enregistrements qui l'utilisaient n'affichent plus de valeur, et leur formulaire de modification demande une autre option avant d'enregistrer |
| Couleurs | Seulement les attributs Liste déroulante et Saisie de tags avec **Activer les couleurs des options** activé |
