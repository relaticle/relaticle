---
title: Travailler avec les entreprises
description: Un enregistrement d'entreprise contient une entreprise, son responsable et ses domaines. Sa page réunit les personnes, tâches, notes et modifications liées.
order: 1
updated: "2026-12-25"
related: [help/records/people-records, help/getting-started/create-your-first-company, help/records/see-who-changed-a-record]
source: 4e77b8a3cd6b
---

Un enregistrement d'entreprise contient une entreprise à qui vous vendez ou avec qui vous travaillez : son responsable, jusqu'à {{ fact:records.max_domains }} domaines par défaut, son LinkedIn, et toutes les personnes, tâches et notes liées. Pour modifier ses détails, ouvrez-la depuis **Entreprises** dans la barre latérale et cliquez sur **Modifier**.

:::who
{{ fact:roles.can.records.update }}
:::

::::steps
1. Cliquez sur **Entreprises** dans la barre latérale. **Toutes les entreprises** liste chaque entreprise, la plus récente en premier.
2. Cliquez sur le nom d'une entreprise pour ouvrir sa page, ou sur **Ouvrir l'aperçu** à côté du nom pour la lire dans un panneau latéral sans quitter la liste.
3. Pour la modifier, cliquez sur **Modifier**, changez **Nom**, **Responsable**, **ICP**, **Domaines**, **LinkedIn** ou vos propres attributs, puis cliquez sur **Sauvegarder les modifications**.
4. Pour ajouter une personne qui y travaille, ouvrez l'onglet **Personnes** et cliquez sur **Créer**. La personne est liée à cette entreprise.
::::

![Une page d'entreprise avec les Détails à gauche et les onglets Overview, Activity, People, Tasks, Notes, Emails et Meetings à droite](/help-assets/records/company-records-1.png)

## Les champs

| Champ | Ce qu'il contient |
|---|---|
| **Nom** | Le nom de l'entreprise. Le seul champ obligatoire |
| **Responsable** | Le membre chargé de l'entreprise. **Créer** vous désigne vous-même |
| **ICP** | Un interrupteur pour « correspond à notre profil de client idéal », pratique comme filtre de liste |
| **Domaines** | Les domaines web de l'entreprise. L'import reconnaît les entreprises existantes grâce à eux |
| **LinkedIn** | La page LinkedIn de l'entreprise |

Chaque attribut personnalisé que votre espace de travail ajoute pour les entreprises apparaît aussi ici.

## La page de l'enregistrement

À gauche figurent **Détails**, **Informations** (qui a créé l'entreprise et quand) et, avec la synchronisation e-mail et agenda active, **Intelligence relationnelle**. Au-dessus se trouvent **Modifier** et le bouton **Actions** (trois points) avec **Copier l'URL de la page**, **Copier l'identifiant** et **Supprimer l'enregistrement**. Sous le nom, deux boutons-icônes ajoutent une note ou une tâche liée, et **Rédiger un e-mail** les accompagne quand l'e-mail est actif. Si votre offre comprend les [séquences](/fr/help/sequences/enroll-people-in-a-sequence), **Inscrire à une séquence** s'y trouve aussi.

| Onglet | Ce qu'il affiche |
|---|---|
| **Aperçu** | La page s'ouvre ici : les points clés, la prochaine tâche à échéance et les dernières activités, notes, tâches et e-mails, chacun avec **Tout voir** |
| **Activité** | Les modifications de l'entreprise, les plus récentes en premier, sur les {{ fact:activity.retention_days }} derniers jours. Voir [Voir qui a modifié un enregistrement](/fr/help/records/see-who-changed-a-record) |
| **Personnes** | Les personnes de cette entreprise, avec **Créer** et **Rechercher** |
| **Tâches**, **Notes** | Les tâches et notes liées ici, avec **Créer**, **Attacher** pour une qui existe déjà, et **Rechercher** |
| **E-mails**, **Réunions** | Les e-mails et réunions liés à l'entreprise, quand la synchronisation e-mail et agenda est active |

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Nom | Obligatoire |
| Domaines | Jusqu'à {{ fact:records.max_domains }} par entreprise, sauf si **Nombre maximal de valeurs** est modifié sur l'attribut. Chaque domaine appartient à une seule entreprise. Un domaine qu'une autre entreprise a déjà est refusé avec « est déjà attribuée à un autre enregistrement » |
| Supprimer **Domaines** | **Domaines** est un attribut marqué **Système**. Vous pouvez le modifier dans **Attributs personnalisés**, mais pas le supprimer. **ICP** et **LinkedIn** peuvent être désactivés |
| Responsable | Un membre par entreprise |
| Opportunités | La page de l'entreprise n'a pas d'onglet pour les opportunités. Filtrez **Opportunités** par **Entreprise** pour les lister |
| Logo | Récupéré depuis le domaine de l'entreprise sur les installations qui ont configuré une source de logos. Il n'y a pas d'envoi de fichier |
| Supprimer une entreprise | Ses personnes, opportunités, tâches et notes restent. Voir [Restaurer un enregistrement supprimé](/fr/help/records/restore-deleted-records) |
