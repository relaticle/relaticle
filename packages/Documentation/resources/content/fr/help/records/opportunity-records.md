---
title: Travailler avec les opportunités
description: Une opportunité contient une vente en cours avec son montant, sa date de clôture et son étape, liée à une entreprise et une personne, sur le board ou en liste.
order: 3
updated: "2026-12-25"
related: [help/getting-started/track-a-deal-through-the-pipeline, help/custom-attributes/edit-the-options-in-a-select-field, help/records/company-records]
source: 578d6aaad4b7
---

Un enregistrement d'opportunité contient une vente en cours : son montant, sa date de clôture, son étape, l'entreprise concernée et votre interlocuteur sur place. **Opportunités** dans la barre latérale ouvre le board **Pipeline**, où chaque opportunité est une carte dans la colonne de son étape, et **Ouvrir l'aperçu** sur la carte affiche l'enregistrement complet.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Cliquez sur **Opportunités** dans la barre latérale. La page s'ouvre sur **Pipeline**, le board.
2. Survolez une carte et cliquez sur **Ouvrir l'aperçu** pour lire l'opportunité dans un panneau latéral. **Ouvrir l'enregistrement** y ouvre sa page complète.
3. Pour la modifier, cliquez sur la carte, changez **Nom**, **Entreprise**, **Interlocuteur** ou tout autre champ, puis cliquez sur **Valider**. Sur la page de l'opportunité, **Modifier** ouvre les mêmes champs avec **Sauvegarder les modifications**.
4. Pour la passer à une autre étape depuis le board, faites glisser la carte dans cette colonne, ou cliquez sur le bouton **Actions** de la carte et choisissez **Déplacer vers**.
5. Après **Déplacer vers**, choisissez la nouvelle étape. La carte passe dans cette colonne.
::::

## Les champs

| Champ | Ce qu'il contient |
|---|---|
| **Nom** | L'objet de la vente. Le seul champ obligatoire |
| **Entreprise** | L'entreprise avec laquelle se fait la vente |
| **Interlocuteur** | La personne avec qui vous travaillez dans l'entreprise |
| **Montant** | Ce que vaut la vente. Les cartes l'affichent par défaut |
| **Date de clôture** | Quand elle doit se conclure. Les cartes affichent « Clôture aujourd'hui », « Clôture demain » ou la date suivie de « (en retard) » |
| **Étape** | Où elle en est dans votre pipeline. Ses options sont vos étapes |

Chaque attribut personnalisé que votre espace de travail ajoute pour les opportunités apparaît aussi ici.

## Le board et la liste

Ouvrez le sélecteur de vue (**Pipeline**) et choisissez **Toutes les opportunités** pour obtenir un tableau triable. Sur le board, **Filtrer** restreint chaque colonne et **Trier** ordonne les cartes à l'intérieur de chaque colonne. Sans tri, les cartes gardent l'ordre dans lequel vous les avez déplacées.

Les **Paramètres de la vue** permettent de configurer le board. **Regroupé par** construit les colonnes à partir d'un autre attribut à choix unique. **Colonnes visibles** masque une colonne, et **Afficher Sans Étape** en ajoute une pour les opportunités sans étape. **Couloirs** divise le board en un couloir par entreprise. **Attributs visibles** choisit ce que montre chaque carte, et **Ajouter un attribut à la vue** en ajoute d'autres. **Afficher les libellés des attributs** et **Masquer les attributs vides** changent la lecture d'une carte.

Les boutons au bout de la ligne de filtres basculent entre **Colonnes réduites** et **Colonnes développées**, et entre **Cartes compactes** et **Cartes complètes**. Chaque colonne a **Ajouter opportunité**, qui en crée une dans cette étape. Le board garde vos paramètres, filtres et tri pour vous seul. Choisissez **Créer une vue** dans le sélecteur de vue pour enregistrer le board comme vue.

Le menu d'en-tête d'une étape peut la renommer, changer sa couleur, la masquer, la réduire ou la supprimer, et activer **Confettis** pour les cartes qui y arrivent. Modifier les étapes demande le droit de gérer les attributs personnalisés. {{ fact:roles.can.fields.manage }}

## La page de l'enregistrement

La page s'ouvre sur **Aperçu**, qui montre l'étape sur une barre de toutes les étapes, puis **Montant**, **Date de clôture**, **Entreprise**, **Interlocuteur** et la prochaine tâche à échéance, ainsi que les dernières activités, notes, tâches et e-mails. Suivent les onglets **Activité**, **Tâches** et **Notes**, plus **E-mails** et **Réunions** quand la synchronisation e-mail et agenda est active. L'en-tête a **Modifier** et le bouton **Actions** (trois points) avec **Copier l'URL de la page**, **Copier l'identifiant** et **Supprimer l'enregistrement**.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Nom | Obligatoire |
| Étape | Une étape par opportunité |
| Entreprise et interlocuteur | Un de chaque |
| Supprimer les attributs intégrés | **Montant**, **Date de clôture** et **Étape** sont des attributs marqués **Système**. Vous pouvez les modifier dans **Attributs personnalisés**, mais pas les supprimer |
| Montant | Une seule devise pour toutes les opportunités, réglée sur l'attribut **Montant** |
