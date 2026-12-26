---
title: Prendre des notes sur vos enregistrements
description: Notes de réunion ou contexte en texte enrichi, liés aux entreprises, personnes et opportunités. Ajoutez-en depuis Notes ou l'onglet Notes d'un enregistrement.
order: 3
updated: "2026-12-26"
related: [help/tasks-and-notes/work-with-tasks, help/records/company-records, help/records/restore-deleted-records]
source: e895c42a7f0b
---

Pour prendre une note sur une entreprise, une personne ou une opportunité, ouvrez son onglet **Notes** et cliquez sur **Créer**. Saisissez un **Titre** de {{ fact:notes.max_title_length }} caractères au plus, écrivez dans **Contenu** et cliquez sur **Créer** pour enregistrer la note sur cet enregistrement.

:::who
{{ fact:roles.can.records.create }}
:::

::::steps
1. Ouvrez la page de l'enregistrement, cliquez sur son onglet **Notes**, puis sur **Créer**. Ou cliquez sur **Notes** dans la barre latérale, puis sur **Créer**, et liez les enregistrements sous **Relations**.
2. Saisissez un **Titre**.
3. Écrivez dans **Contenu**. Tapez `/` pour ajouter un titre, une liste, un tableau ou une image.
4. Cliquez sur **Créer**, ou sur **Créer & Ajouter un autre** pour ajouter la suivante.
::::

## Une note sur plusieurs enregistrements

Une note peut se trouver sur plusieurs enregistrements à la fois, par exemple une entreprise et les deux personnes présentes à la réunion. Ajoutez-les sous **Relations** en écrivant la note, ou cliquez plus tard sur **Modifier** pour en ajouter.

Dans l'onglet **Notes** d'une entreprise ou d'une opportunité, **Attacher** lie une note qui existe déjà, et **Détacher** dans le menu **Actions** d'une ligne retire seulement le lien. L'onglet **Notes** d'une personne n'a ni **Attacher** ni **Détacher** : modifiez plutôt les **Relations** de la note. **Supprimer l'enregistrement** est différent, car il retire la note de tous les enregistrements où elle se trouve.

## Retrouver une note

- **Notes** dans la barre latérale s'ouvre sur **Cartes**, les plus récentes en premier, regroupées en « Créées aujourd'hui », « Créées cette semaine » et ainsi de suite. **Rechercher** y cherche dans les titres des notes, et **Filtrer** restreint les cartes.
- Choisissez **Toutes les notes** dans le sélecteur de vue pour un tableau avec **Titre**, **Relations**, **Créé par** et **Créé le**.
- L'onglet **Notes** de chaque enregistrement liste ses notes, avec son propre champ **Rechercher**.
- **Recherche** dans la barre latérale trouve une note par son titre ou son texte.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Titre | Obligatoire, {{ fact:notes.max_title_length }} caractères au plus. Un titre plus long est refusé à l'enregistrement |
| **Contenu** | Un attribut système : vous ne pouvez ni le supprimer ni changer son type |
| Listes de contrôle | Seule la **Description** d'une tâche en a. Dans une note, utilisez une liste à puces |
| Images dans **Contenu** | PNG, JPEG, GIF ou WebP, jusqu'à {{ fact:editor.max_image_size }} chacune |
| Qui voit une note | Tous les membres de l'espace de travail qui voient les enregistrements. Il n'y a pas de notes privées |
| Recherche | **Rechercher** dans **Cartes** ne trouve que les titres. **Recherche** dans la barre latérale lit aussi le texte de **Contenu** |
| Onglet d'une personne | Ni **Attacher** ni **Détacher**. Modifiez plutôt les **Relations** de la note |
| Supprimer | Retire la note de tous les enregistrements. Elle passe dans **Enregistrements supprimés**, voir [Restaurer un enregistrement supprimé](/fr/help/records/restore-deleted-records) |
