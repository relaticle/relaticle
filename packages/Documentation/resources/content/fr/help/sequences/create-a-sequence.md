---
title: Créer une séquence
description: Ajoutez des étapes de relance, réglez l'attente avant chacune et publiez. Vous pouvez aussi demander à Rela de modifier une séquence ouverte.
order: 1
updated: "2026-12-24"
related: [help/sequences/enroll-people-in-a-sequence, help/sequences/let-steps-run-without-a-person, help/ai-assistant/approve-what-the-assistant-changes]
source: fd6a9e4c7128
---

Cliquez sur **Séquences** dans la barre latérale, puis sur **Nouvelle séquence**, ajoutez vos étapes et publiez-les. Rien ne commence tant que vous n'avez pas [inscrit un enregistrement](/fr/help/sequences/enroll-people-in-a-sequence).

:::who
{{ fact:roles.can.records.create }}
:::

Par exemple, une séquence vous rappelle d'envoyer un récapitulatif le jour d'une démo, d'appeler deux jours plus tard, puis de conclure. Si la personne répond, elle s'arrête là.

## La créer et la publier

::::steps
1. Cliquez sur **Séquences** dans la barre latérale, puis sur **Nouvelle séquence**. Saisissez un **Nom**, par exemple "Relance après une démo".
2. Cliquez sur **Ajouter une étape à la séquence** et choisissez une étape.
3. Donnez un titre à l'étape. Une étape d'e-mail a aussi un **Objet** et un **Message**.
4. Réglez l'attente avant chaque étape en jours calendaires ou en jours ouvrés. La ligne au-dessus de l'étape 1 indique quand elle commence, par exemple **tout de suite**.
5. Cliquez sur **Publier** en haut de la page.
6. Cliquez sur **Activer**. La séquence accepte maintenant de nouvelles inscriptions.
::::

![Une séquence dans l'éditeur. L'étape 1 commence tout de suite et est un rappel d'e-mail avec un objet et un message, suivi d'une attente et d'une tâche pour appeler la personne](/help-assets/sequences/create-a-sequence-1.png)

Tapez deux accolades ouvrantes dans un message pour insérer une variable, comme le prénom de la personne. Relaticle la remplit pour chaque enregistrement.

**Aperçu** montre les étapes sans les commandes de modification.

## La modifier plus tard

Relaticle enregistre de lui-même chaque modification dans le brouillon. Les nouvelles inscriptions utilisent la version publiée jusqu'à ce que vous cliquiez de nouveau sur **Publier**.

Une étape inachevée, par exemple sans titre, bloque l'enregistrement de tout le brouillon. Le haut de la page indique alors **Non enregistré** et la raison. Terminez l'étape et tout s'enregistre.

Pour abandonner des modifications non publiées, cliquez sur le statut à côté d'**Aperçu**, puis sur **Annuler les modifications**. Le brouillon revient à la version publiée. Cette action est irréversible.

## Les étapes

| Étape | Ce qui se passe le jour prévu |
|---|---|
| **Rappel d’e-mail** | Une tâche pour envoyer l'e-mail que vous avez écrit. Relaticle ne l'envoie pas |
| **Tâche** | Une tâche pour une personne, comme un appel, un message LinkedIn ou un devis |
| **Note** | Relaticle ajoute une note à l'enregistrement |
| **Modification de la fiche** | Relaticle renseigne ou vide des champs de l'enregistrement |

Une étape d'e-mail peut faire plus qu'un rappel. Sous **À l’échéance**, choisissez **Brouillon à vérifier** ou **Envoyer automatiquement**. Ces deux choix, ainsi que les étapes **Note** et **Modification de la fiche**, attendent qu'un propriétaire ou un administrateur les active. Voir [Laisser des étapes se faire sans personne](/fr/help/sequences/let-steps-run-without-a-person).

Une tâche va au **Responsable de l’inscription**, sauf si l'étape désigne un autre membre. **En cas de retard** décide de ce qui se passe quand personne ne répond à temps à une étape :

- **La fermer à l’étape suivante** est le choix par défaut. L'étape se ferme quand la suivante arrive à échéance. Elle attend si l'étape suivante se fait sans personne. La dernière étape se ferme 14 jours après sa date.
- **Me demander** garde l'étape ouverte jusqu'à ce que vous y répondiez ou la passiez.
- **Obligatoire** la garde ouverte, et on ne peut pas la passer.

## Modifier une séquence avec Rela

Ouvrez une séquence, cliquez sur **Demander à Rela** et dites quoi changer, comme "raccourcis le premier e-mail" ou "attends trois jours ouvrés avant l'appel". Rela, l'assistant IA intégré, sait quelle séquence est ouverte et montre la modification sur une carte, avec l'ancien texte et le nouveau.

Cliquez sur **Enregistrer** sur la carte. La page ouverte se met à jour seule et marque chaque étape changée avec **Modifiée à l’instant**.

Relaticle enregistre ce que vous avez écrit avant d'envoyer votre message. Si vous modifiez la séquence pendant que la carte attend, la carte n'est plus à jour et ne peut pas être enregistrée. Demandez de nouveau à Rela.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Étapes | Jusqu'à {{ fact:sequences.max_steps }} dans une séquence |
| Attente | De 0 à {{ fact:sequences.max_wait_days }} jours avant une étape |
| Jours ouvrés | Excluent le samedi et le dimanche. Les jours fériés comptent comme des jours ouvrés |
| Jours et horaires actifs | Au départ, du lundi au vendredi, de 09:00 à 17:00 dans votre fuseau horaire. Changez-les dans **Paramètres**, sous **Calendrier** |
| Suppression | Une séquence peut être renommée, mais pas supprimée. Désactivez **Nouvelles inscriptions** pour la retirer |
| Offre | Sur Relaticle Cloud, une offre payante. L'[essai](/fr/help/workspace/billing-and-plans) ne comprend pas les séquences |
| Rôles | Les lecteurs peuvent lire une séquence, mais ne peuvent ni la modifier ni inscrire quelqu'un |
