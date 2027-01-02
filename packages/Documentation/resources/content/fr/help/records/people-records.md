---
title: Travailler avec les personnes
description: Un enregistrement de personne garde les e-mails, le téléphone, le poste et l'entreprise de quelqu'un, et sa page réunit ses tâches, notes et modifications.
order: 2
updated: "2026-12-25"
related: [help/records/company-records, help/getting-started/add-your-first-person]
source: 07f33d56abb1
---

Un enregistrement de personne contient des informations sur quelqu'un avec qui vous travaillez : jusqu'à {{ fact:records.max_emails }} adresses e-mail par défaut, un téléphone, un poste, un profil LinkedIn et son entreprise. Cliquez sur **Personnes** dans la barre latérale, puis sur un nom pour ouvrir sa page, où **Modifier** change ses détails et où les onglets contiennent ses tâches, notes et historique.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Cliquez sur **Personnes** dans la barre latérale. La liste affiche l'entreprise, les e-mails et le poste de chaque personne.
2. Cliquez sur un nom pour ouvrir la page de la personne, ou sur **Ouvrir l'aperçu** à côté pour la lire dans un panneau latéral.
3. Pour la modifier, cliquez sur **Modifier**, changez **Nom**, **Entreprise**, **E-mails**, **Numéro de téléphone**, **Poste**, **LinkedIn** ou vos propres attributs, puis cliquez sur **Sauvegarder les modifications**.
4. Si son entreprise n'est pas encore dans Relaticle, cliquez sur **Créer une entreprise** à côté de **Entreprise**, renseignez les informations de l'entreprise et enregistrez-la. Elle est alors choisie dans **Entreprise**, prête à être enregistrée avec la personne.
::::

Vous pouvez aussi ajouter une personne depuis l'onglet **Personnes** d'une entreprise, ce qui la lie à cette entreprise, ou en ajouter beaucoup à la fois [par import](/fr/help/import/what-each-record-type-needs).

## Les champs

| Champ | Ce qu'il contient |
|---|---|
| **Nom** | Le nom de la personne. Le seul champ obligatoire |
| **Entreprise** | La seule entreprise à laquelle elle appartient. Il renvoie vers la page de l'entreprise |
| **E-mails** | Ses adresses e-mail. L'import reconnaît les personnes existantes grâce à elles |
| **Numéro de téléphone** | Un numéro, avec un sélecteur de pays |
| **Poste** | Son rôle |
| **LinkedIn** | Son profil LinkedIn |

Chaque attribut personnalisé que votre espace de travail ajoute pour les personnes apparaît aussi ici.

## La page de l'enregistrement

La page a le même en-tête qu'une entreprise : **Modifier**, le bouton **Actions** (trois points) avec **Copier l'URL de la page**, **Copier l'identifiant** et **Supprimer l'enregistrement**, et des boutons-icônes qui ajoutent une note ou une tâche liée. Si votre offre comprend les [séquences](/fr/help/sequences/enroll-people-in-a-sequence), **Inscrire à une séquence** s'y trouve aussi. Ses onglets sont **Aperçu**, **Activité**, **Tâches** et **Notes**, plus **E-mails** et **Réunions** quand la synchronisation e-mail et agenda est active. Une personne n'a pas d'onglet **Personnes**. Ouvrez son entreprise pour voir ses collègues.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Nom | Obligatoire |
| E-mails | Jusqu'à {{ fact:records.max_emails }} par personne, sauf si **Nombre maximal de valeurs** est modifié sur l'attribut. Chaque adresse appartient à une seule personne. Une adresse qu'une autre personne a déjà est refusée avec « est déjà attribuée à un autre enregistrement » |
| Supprimer **E-mails** | **E-mails** est un attribut marqué **Système**. Vous pouvez le modifier dans **Attributs personnalisés**, mais pas le supprimer. **Numéro de téléphone**, **Poste** et **LinkedIn** peuvent être désactivés |
| Entreprise | Une entreprise par personne |
| Numéro de téléphone | Un numéro par personne |
