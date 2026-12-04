---
title: Interroger l'assistant sur vos données
description: Discutez avec votre CRM en langage naturel. Recherchez des enregistrements, résumez votre pipeline et obtenez des réponses rapides.
order: 1
updated: "2026-10-05"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/getting-started/find-anything-with-search-and-filters]
source: 888ac20ed301
---

L'assistant lit les entreprises, personnes, opportunités, tâches et notes de
votre espace de travail. Vous pouvez donc poser des questions au lieu de
parcourir des listes : « quelles opportunités se concluent ce mois-ci ? »,
« résume tout ce que nous savons sur Acme », « quelle est la valeur totale du
pipeline par étape ? ».

Il y a trois façons de commencer :

- La page **Accueil** est un chat. Saisissez votre message dans **Posez votre
  question...** et envoyez.
- Cliquez sur **Demander à Rela** dans la barre du haut pour ouvrir le panneau
  de chat par-dessus la page où vous êtes.
- Choisissez une conversation passée dans **Chats** dans la barre latérale, ou
  appuyez sur `n` pour en démarrer une nouvelle.

![Une conversation de chat répondant à « which deals are closing this month » avec une liste d'opportunités et un tableau de la valeur du pipeline par étape](/help-assets/ai-assistant/ask-questions-about-your-data-1.png)

## Cibler des enregistrements précis

Saisissez **@** dans la zone de message pour mentionner un enregistrement. Les
personnes, entreprises, opportunités, tâches et notes apparaissent au fil de
la frappe. Un enregistrement mentionné est transmis directement à l'assistant,
donc « quel est l'état de @Q1 Enterprise Deal ? » n'exige aucune explication
supplémentaire.

Quand vous ouvrez le panneau de chat depuis la page d'un enregistrement,
l'assistant sait déjà lequel vous regardez. Une petite pastille de contexte
au-dessus de la zone de message l'indique, et vous pouvez la fermer si vous ne
voulez pas de ce contexte.

## Ce à quoi il peut répondre

- **Trouver des éléments** : il cherche dans les enregistrements comme vous
  pouvez le faire et ajoute un lien vers chaque enregistrement qu'il mentionne.
- **Résumés** : une synthèse d'une entreprise et de tout ce qui lui est
  rattaché, ou une vue d'ensemble de l'espace de travail.
- **Calculs sur le pipeline** : nombres et totaux regroupés par étape ou par
  entreprise, directement à partir de vos données d'opportunités.
- **Votre équipe** : qui fait partie de l'espace de travail, pour assigner du
  travail.

Vous pouvez joindre à un message un fichier CSV, TXT ou MD de {{ fact:chat.max_attachment_size }} maximum.
Rela propose les enregistrements qu'il contient, 25 à la fois au maximum. Pour
un CSV plus volumineux de personnes ou d'entreprises, il renvoie vers
l'assistant d'import avec vos colonnes déjà associées.

Pour tout ce qu'il ne peut pas faire dans le chat, comme exporter des
enregistrements vers un fichier, il vous renvoie vers la bonne page au lieu de
deviner.

## Gérer vos conversations

Chaque chat est enregistré. Dans le groupe **Chats** de la barre latérale, vous
pouvez renommer ou supprimer une conversation depuis sa ligne. **Tous les chats**
ouvre la liste de toutes les conversations, avec une recherche. Les titres sont
générés automatiquement à partir du premier échange.

Chaque réponse a des commandes en dessous : la copier, la régénérer, ou la noter
d'un pouce levé ou baissé pour que l'équipe sache comment se comporte
l'assistant. Vous pouvez aussi modifier un message déjà envoyé, et la
conversation reprend à partir de ce point.

## Limites de débit

La limite de messages par minute est partagée dans tout l'espace de travail.
Si votre équipe envoie plus vite, le chat affiche **Envoi trop rapide** avec un
compte à rebours et envoie votre message automatiquement à l'ouverture de la
fenêtre, donc rien n'est perdu. Un message peut contenir jusqu'à 5 000
caractères.
