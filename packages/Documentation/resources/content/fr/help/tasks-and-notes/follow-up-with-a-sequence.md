---
title: Relancer avec une séquence
description: Une séquence est une liste d'étapes avec une attente avant chacune. Inscrivez une personne, et chaque étape devient une tâche le jour prévu.
order: 4
updated: "2026-12-24"
related: [help/tasks-and-notes/let-a-sequence-work-by-itself, help/tasks-and-notes/work-with-tasks, help/ai-assistant/approve-what-the-assistant-changes]
source: e4057970f506
---

Cliquez sur **Séquences** dans la barre latérale, puis sur **Nouvelle séquence**, ajoutez vos étapes, publiez-les et cliquez sur **Inscrire** pour la démarrer avec une personne. Chaque étape devient une tâche le jour prévu, et vous notez le résultat avant que la suivante soit planifiée.

:::who
{{ fact:roles.can.records.create }}
:::

Par exemple, une séquence vous donne le jour d'une démo la tâche d'envoyer un récapitulatif, deux jours plus tard la tâche d'appeler, puis la tâche de conclure. Si la personne répond, vous vous arrêtez là.

## La créer et la publier

::::steps
1. Cliquez sur **Séquences** dans la barre latérale, puis sur **Nouvelle séquence**. Saisissez un **Nom**, par exemple "Relance après une démo".
2. Cliquez sur **Ajouter une étape à la séquence** et choisissez une étape.
3. Donnez un titre à l'étape. Une étape d'e-mail a aussi un **Objet** et un **Message**. Tapez deux accolades ouvrantes dans le message pour insérer une variable, comme le prénom de la personne.
4. Réglez l'attente avant chaque étape en jours calendaires ou en jours ouvrés. La ligne au-dessus de l'étape 1 indique quand elle commence, par exemple **tout de suite**.
5. Cliquez sur **Publier la version 1**. Le panneau d'état s'ouvre.
6. Activez **Nouvelles inscriptions**.
::::

![Une séquence dans l'éditeur. L'étape 1 commence tout de suite et est un rappel d'e-mail avec un objet et un message, suivi d'une attente et d'un rappel d'appel](/help-assets/tasks-and-notes/follow-up-with-a-sequence-1.png)

**Aperçu** montre les étapes sans les commandes de modification. Vos changements ultérieurs restent dans le brouillon jusqu'à la prochaine publication.

## Les étapes

| Étape | Ce qui se passe le jour prévu |
|---|---|
| **Rappel d’e-mail** | Une tâche pour envoyer l'e-mail que vous avez écrit. Relaticle ne l'envoie pas |
| **Rappel d’appel** | Une tâche pour passer un appel |
| **Tâche interne** | Une tâche pour autre chose, comme préparer un devis |
| **Note** | Relaticle ajoute une note à l'enregistrement, sans une personne |
| **Modification de la fiche** | Relaticle renseigne ou vide des champs de l'enregistrement, sans une personne |

Les étapes **Note** et **Modification de la fiche** attendent qu'un propriétaire ou un administrateur les active. Voir [Laisser une séquence travailler seule](/fr/help/tasks-and-notes/let-a-sequence-work-by-itself).

Une tâche va au **Responsable de l’inscription**, sauf si l'étape désigne un autre membre. **En cas de retard** décide de ce qui se passe quand personne ne répond à temps à une étape :

- **Me demander** garde l'étape ouverte jusqu'à ce que vous y répondiez ou la passiez.
- **Obligatoire** la garde ouverte, et on ne peut pas la passer.
- **Expirer à l’étape suivante** la ferme quand l'étape suivante arrive à échéance. La dernière étape ne peut pas l'utiliser.

## Inscrire des personnes

Vous pouvez partir de quatre endroits :

- Dans la séquence, cliquez sur **Inscrire** et cherchez des enregistrements.
- Dans une liste comme **Personnes**, cochez les lignes et cliquez sur **Inscrire à une séquence**.
- Sur la page d'un enregistrement, cliquez sur l'icône **Inscrire à une séquence**.
- Demandez à Rela, l'assistant IA intégré.

La fenêtre montre le plan de chaque enregistrement avec les vraies dates avant que quoi que ce soit commence. Vous pouvez y changer le texte ou une attente pour un seul enregistrement. Il manque quelque chose à un enregistrement marqué **À vérifier**, comme une personne ou une adresse e-mail. Cliquez sur **Inscrire** quand le plan est bon.

Si la personne a déjà des relances ouvertes dans une autre séquence, le nouveau parcours attend que son responsable clique sur **Démarrer quand même**.

## Avancer dans les étapes

Ouvrez la séquence et cliquez sur **Destinataires**. Choisissez une personne pour voir l'étape en cours, celles qui restent et ce qui s'est déjà passé.

- Pour un e-mail, envoyez-le depuis votre boîte mail et cliquez sur **Enregistrer l’e-mail envoyé**.
- Pour un appel, cliquez sur **Sans réponse** pour passer à l'étape suivante, ou sur **Personne jointe** pour terminer le parcours.
- Pour une tâche, cliquez sur **Terminer la tâche**.

Indiquez quand vous l'avez fait sous **Heure réelle de la tentative** et cliquez sur **Confirmer**. L'attente suivante part de ce moment. Vous pouvez aussi marquer la tâche comme terminée dans **Tâches**. Cela termine une étape **Tâche interne**, mais pour un e-mail ou un appel la séquence demande toujours le résultat.

![L'onglet Destinataires d'une séquence. L'étape en cours d'une personne est un rappel d'appel, avec les boutons Personne jointe et Sans réponse, au-dessus de la liste des étapes](/help-assets/tasks-and-notes/follow-up-with-a-sequence-2.png)

**Mettre en pause**, **Reprendre**, **Arrêter**, **Réattribuer** et **Passer l’étape** agissent sur le parcours d'une seule personne. Une pause ou un arrêt demande un motif.

## Quand une séquence se termine seule

Un parcours se termine après sa dernière étape, ou plus tôt quand il n'y a plus rien à relancer. Ouvrez **Paramètres** et regardez sous **Sorties**.

- **Le destinataire répond** est toujours actif. Cela fonctionne pour un e-mail lié au parcours : ouvrez donc le parcours et utilisez **Lier un e-mail envoyé** après l'envoi.
- **Réunion planifiée** termine le parcours quand une nouvelle réunion avec la personne est confirmée dans l'agenda du responsable.
- **Étape de l’opportunité** le termine quand l'opportunité atteint une étape que vous choisissez.

Les réponses et les réunions demandent une [boîte mail connectée](/fr/help/email-and-calendar/connect-your-google-account). Si Relaticle n'est pas sûr qu'une réponse appartienne au parcours, il le met en pause et demande au responsable.

## Modifier une séquence avec Rela

Ouvrez une séquence, cliquez sur **Demander à Rela** et dites quoi changer, comme "raccourcis le premier e-mail" ou "attends trois jours ouvrés avant l'appel". Rela sait quelle séquence est ouverte et montre la modification sur une carte, avec l'ancien texte et le nouveau.

Cliquez sur **Enregistrer** sur la carte. La page ouverte se met à jour seule et marque chaque étape changée avec **Modifiée à l’instant**. Le texte non enregistré passe dans le brouillon quand vous envoyez le message. Si vous écrivez pendant que la carte attend, vous choisissez entre **Annuler mes modifications** et **Enregistrer mon brouillon à la place**.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Étapes | Jusqu'à {{ fact:sequences.max_steps }} dans une séquence |
| Attente | De 0 à {{ fact:sequences.max_wait_days }} jours avant une étape |
| Enregistrements à la fois | Jusqu'à {{ fact:sequences.max_records }} |
| Jours ouvrés | Excluent le samedi et le dimanche. Les jours fériés comptent comme des jours ouvrés |
| Jours et horaires actifs | Au départ, du lundi au vendredi, de 09:00 à 17:00 dans votre fuseau horaire. Changez-les dans **Paramètres**, sous **Calendrier** |
| Inscriptions en cours | Gardent la version avec laquelle elles ont commencé. Publier ne change que les nouvelles |
| **Nouvelles inscriptions** désactivées | Empêche de nouveaux enregistrements de commencer. Celles en cours continuent |
| Suppression | Une séquence peut être renommée, mais pas supprimée. Désactivez **Nouvelles inscriptions** pour la retirer |
| Rôles | Les lecteurs peuvent lire une séquence, mais ne peuvent ni la modifier ni inscrire quelqu'un |
