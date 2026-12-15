---
title: Colonnes importables par type d'enregistrement
description: Chaque import exige une colonne Nom ou Titre. Les autres remplissent des attributs ou lient les lignes à des entreprises, personnes, opportunités et membres.
order: 2
updated: "2026-12-04"
related: [help/import/prepare-your-csv, help/import/update-existing-records, help/import/fix-import-errors]
source: 9849003651a1
---

Chaque import a besoin d'une colonne associée : **Nom** pour les entreprises, les personnes et les opportunités, et **Titre** pour les tâches et les notes. Chaque autre colonne associée remplit un attribut, lie la ligne à un autre enregistrement par **Faire correspondre par**, ou désigne l'enregistrement à mettre à jour en tant qu'**ID de l'enregistrement**.

| Type d'enregistrement | Colonne obligatoire | Met à jour un enregistrement trouvé par |
|---|---|---|
| Entreprises | Nom | ID de l'enregistrement, domaine |
| Personnes | Nom | ID de l'enregistrement, e-mail, téléphone |
| Opportunités | Nom | ID de l'enregistrement |
| Tâches | Titre | ID de l'enregistrement |
| Notes | Titre | Jamais : chaque ligne ajoute une note |

## Lier une colonne à des enregistrements existants

| Type d'enregistrement | Liens que vous pouvez associer |
|---|---|
| Entreprises | **Responsable** |
| Personnes | **Entreprise** |
| Opportunités | **Entreprise**, **Interlocuteur** |
| Tâches | **Entreprises**, **Personnes**, **Opportunités**, **Assigné à** |
| Notes | **Entreprises**, **Personnes**, **Opportunités** |

Un attribut personnalisé de type Enregistrement est aussi un lien, et s'associe de la même façon.

Une colonne de lien s'associe toute seule avec **ID de l'enregistrement** sélectionné, ce qui ne fonctionne que si la colonne contient les ID d'un export. Sinon, choisissez le champ que contient votre fichier :

::::steps
1. À l'étape **Associer**, ouvrez l'attribut à côté de la colonne de lien, par exemple **Entreprise**.
2. Pointez le lien dans la liste pour ouvrir **Faire correspondre par**.
3. Choisissez le champ que contient votre colonne : **ID de l'enregistrement**, **Domaine**, **E-mail**, **Téléphone** ou **Nom**.
::::

| Faire correspondre par | Fonctionne pour | Quand aucun enregistrement ne correspond |
|---|---|---|
| **ID de l'enregistrement** | Tous les liens | La valeur est signalée à l'étape **Vérifier** et n'est pas liée |
| **Domaine** | Entreprises | Une entreprise avec ce domaine est ajoutée et liée |
| **E-mail**, **Téléphone** | Personnes | Une personne avec cet e-mail ou ce téléphone est ajoutée et liée |
| **E-mail** | Responsable, Assigné à | La valeur est signalée. Seuls les membres de l'espace de travail peuvent être responsables et assignés |
| **Nom** | Entreprises, personnes | Un nouvel enregistrement est ajouté, même s'il en existe déjà un de ce nom. Les lignes d'un même fichier qui utilisent ce nom partagent cet enregistrement |

## Fichiers d'exemple

Ces fichiers ont été importés comme indiqué, chacun avec ses liens réglés sur **Domaine** ou **E-mail**. Leurs noms de colonnes viennent d'un espace de travail aux noms d'attributs en anglais.

```
Name,Domain,LinkedIn,Account Owner
Ramp,ramp.com,https://www.linkedin.com/company/ramp,pro@relaticle.test
Loom,loom.com,https://www.linkedin.com/company/loom,pro@relaticle.test
```

```
Name,Email,Phone,Job Title,Company
Karim Atiyeh,karim@ramp.com,+1 212 555 0101,CTO,ramp.com
Joe Thomas,joe@loom.com,+1 415 555 0102,CEO,loom.com
```

```
Name,Company,Point of Contact,Amount,Stage,Close Date
Ramp Expense Sync,ramp.com,karim@ramp.com,24000,Qualification,2027-02-15
```

```
Title,Assignee,Company,Due Date,Priority,Status
Send Ramp the security questionnaire,pro@relaticle.test,ramp.com,2027-01-10 09:00:00,High,To do
```

```
Title,Company,Person
Notes from the Ramp discovery call,ramp.com,karim@ramp.com
```

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Types d'enregistrements | {{ fact:import.record_types }}, un par fichier |
| Responsables et assignés | Membres de l'espace de travail uniquement, par e-mail ou ID de l'enregistrement. Une adresse qui n'appartient à aucun membre est signalée |
| Liens vers des opportunités | Les tâches et les notes lient des opportunités par ID de l'enregistrement uniquement |
| Notes | Toujours ajoutées comme nouvelles notes, même avec une colonne `ID` |
| Enregistrements liés qu'il ajoute | Une entreprise ajoutée par **Domaine** ou une personne ajoutée par **E-mail** ou **Téléphone** porte cette valeur comme nom et rien d'autre. Importez d'abord les entreprises et les personnes pour l'éviter |
