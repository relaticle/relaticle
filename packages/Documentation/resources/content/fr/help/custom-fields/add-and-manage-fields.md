---
title: Ajouter, modifier, archiver, supprimer
description: Ajoutez un attribut sous Attributs personnalisés. Désactivez-le pour l'archiver avec ses valeurs, puis supprimez-le depuis le groupe Archivé.
order: 2
updated: "2026-12-05"
related: [help/custom-fields/field-types-you-can-add, help/custom-fields/control-where-a-field-appears, help/getting-started/use-custom-fields]
source: 96bf6c84f697
---

Ajoutez un attribut dans **Paramètres de l'espace de travail**, **Attributs personnalisés** avec **Ajouter un attribut** et un nom de {{ fact:attributes.max_name_length }} caractères au plus, puis changez-le avec **Modifier** dans le menu de sa ligne. Pour le retirer sur cette page, choisissez d'abord **Désactiver**, qui garde ses valeurs, puis **Supprimer** dans le groupe **Archivé**, qui efface chaque valeur pour de bon.

:::who
{{ fact:roles.can.fields.manage }}
:::

::::steps
1. Cliquez sur le nom de votre espace de travail en haut de la barre latérale, puis sur **Paramètres de l'espace de travail** et sur l'onglet **Attributs personnalisés**.
2. Choisissez le type d'enregistrement à gauche : **opportunités**, **personnes**, **entreprises**, **notes** ou **tâches**.
3. Cliquez sur **Ajouter un attribut**, choisissez un **Type** et saisissez un **Nom**.
4. Pour un type à choix, cliquez sur **Ajouter une option** une fois par choix et nommez-le.
5. Réglez les interrupteurs sous **Paramètres**, puis cliquez sur **Soumettre**.
::::

![L'onglet Custom attributes des entreprises, avec Domains marqué System et Unique, puis LinkedIn, ICP, Customer Tier et VAT Number](/help-assets/custom-fields/add-and-manage-fields-1.png)

L'attribut apparaît aussitôt dans les formulaires de ce type d'enregistrement, pour tout l'espace de travail. Depuis une liste ou un board, vous pouvez aussi passer par **Paramètres de la vue**, **Ajouter un attribut à la vue**, **Créer un attribut** pour en ajouter un avec moins de réglages.

## Modifier et réordonner

Choisissez **Modifier** dans le menu d'une ligne pour ouvrir **Modifier l'attribut**. Vous pouvez changer le nom (sauf sur un attribut système), les réglages et les options, mais pas le **Type**, ni **Chiffré** une fois l'attribut enregistré. Faites glisser une ligne par sa poignée pour réordonner les attributs. Les formulaires et les pages d'enregistrement suivent cet ordre.

## Archiver et supprimer

**Désactiver** déplace un attribut dans le groupe **Archivé** en bas du tableau. Il quitte les formulaires, les pages d'enregistrement, les listes et les filtres, et chaque valeur stockée est conservée. **Activer** dans le même menu le ramène avec ses valeurs.

**Supprimer** n'apparaît que dans le menu d'un attribut archivé. Une fois **Supprimer l'attribut** confirmé, l'attribut, ses options et chaque valeur que les enregistrements avaient pour lui disparaissent, et rien ne les ramène.

Vous pouvez aussi demander à Rela, l'assistant IA intégré, de supprimer un attribut, et chaque étape attend votre approbation. {{ fact:roles.can.fields.manage }} Rela refuse un attribut système, et un attribut actif pour lequel des enregistrements ont encore des valeurs. Pour celui-ci, Rela propose d'abord de le désactiver, puis de le supprimer. Un attribut actif sans aucune valeur, Rela peut le supprimer tout de suite.

## Attributs système

Un badge **Système** marque **E-mails** sur les personnes, **Domaines** sur les entreprises, **Montant**, **Date de clôture** et **Étape** sur les opportunités, **Statut** et **Priorité** sur les tâches, et **Contenu** sur les notes. Le menu de leur ligne ne propose que **Modifier**, où vous pouvez changer leurs réglages et les options d'une sélection comme **Étape**.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Noms | Jusqu'à {{ fact:attributes.max_name_length }} caractères. Un nom déjà utilisé sur ce type d'enregistrement est refusé avec « La valeur du champ nom est déjà utilisée. » |
| Type et **Chiffré** | Fixés une fois l'attribut enregistré |
| Attributs par type d'enregistrement | **Créer un attribut** et Rela s'arrêtent à {{ fact:attributes.max_per_record_type }}, attributs archivés et système compris. **Ajouter un attribut** dans les paramètres n'a pas de plafond |
| Suppression | Sur la page des paramètres, seulement depuis le groupe **Archivé**. Toujours définitive, sans annulation |
| Attributs système | Ne peuvent être ni renommés, ni changés de type, ni désactivés, ni supprimés |
