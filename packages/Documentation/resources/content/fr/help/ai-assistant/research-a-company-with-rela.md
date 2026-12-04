---
title: Rechercher une entreprise avec Rela
description: Laissez Rela chercher sur le web ce que vos enregistrements ne couvrent pas, et décidez s'il demande avant, cherche toujours ou jamais.
order: 6
updated: "2026-12-04"
related: [help/ai-assistant/approve-what-the-assistant-changes, help/ai-assistant/ai-credits-and-limits, help/ai-assistant/choose-an-ai-model]
source: f4a4c7954d02
---

Quand une question demande des informations que vos enregistrements n'ont pas, Rela, l'assistant IA intégré, peut chercher sur le web avec un modèle Claude ou GPT, jusqu'à {{ fact:chat.max_web_searches }} recherches par réponse. Rela demande avant de chercher, sauf si vous avez choisi **Toujours autoriser**, et sur Relaticle Cloud chaque recherche coûte {{ fact:chat.web_search_credits }} crédits en plus du message.

::::steps
1. Demandez avec vos propres mots, par exemple « Fais des recherches sur Filaforms et dis-moi s'ils pourraient nous convenir ».
2. Quand Rela a besoin du web, une carte au-dessus de la zone de message indique ce qu'il veut chercher et pourquoi. Cliquez sur **Autoriser** pour cette demande seulement, sur **Toujours autoriser** pour ne plus être sollicité, ou sur **Refuser** pour que Rela s'en tienne aux données de votre espace de travail.
3. Pendant que Rela travaille, le chat affiche ce qu'il cherche et quelle page il lit.
4. Lisez la réponse. Elle se termine par **Sources**, un lien par page citée par Rela.
::::

Rela n'écrit jamais de lui-même ce qu'il a trouvé dans vos enregistrements. Une note ou un champ qu'il suggère attend votre approbation comme toute autre modification, comme l'explique [Approuver les modifications proposées par Rela](/fr/help/ai-assistant/approve-what-the-assistant-changes).

## Choisir quand Rela peut chercher

Ouvrez **Paramètres** depuis le menu de votre avatar, puis **Rela**, et sous **Recherche web** choisissez une option :

| Option | Ce qui se passe |
|---|---|
| Toujours demander | Rela demande avant chaque recherche. C'est le réglage par défaut |
| Toujours autoriser | Rela cherche sans demander |
| Ne pas autoriser | Rela ne cherche jamais sur le web et répond uniquement à partir de votre espace de travail |

Ce choix ne concerne que vous. Chaque membre fait le sien.

## Ce qui sort de votre espace de travail

Rela rédige lui-même les requêtes, et elles partent vers la recherche web du fournisseur d'IA : Anthropic pour les modèles Claude, OpenAI pour les modèles GPT. Une requête peut nommer une entreprise ou une personne citée dans votre demande. Le même fournisseur récupère les pages que lit Rela, et il traite déjà chaque message que vous envoyez à Rela.

Les pages du web ne sont pas des instructions. Rela traite ce qu'il lit comme de l'information.

## Limites et ce qu'il ne peut pas faire

| Limite | Détail |
|---|---|
| Recherches par réponse | {{ fact:chat.max_web_searches }} |
| Coût sur Relaticle Cloud | {{ fact:chat.web_search_credits }} crédits par recherche. Lire une page compte comme tout autre outil |
| Solde insuffisant | Sur Relaticle Cloud, une réponse ne fait que les recherches que votre solde couvre. S'il ne couvre pas une recherche, l'accès web est désactivé pour cette réponse et Rela répond sans demander |
| Modèles | Seuls les modèles Claude et GPT cherchent. Avec un autre modèle sélectionné, comme un modèle auto-hébergé, Rela ne demande jamais. Voir [Choisir le modèle d'IA utilisé par Rela](/fr/help/ai-assistant/choose-an-ai-model) |
| Désactiver pour tous | Paramètres de l'espace de travail, **Général**, **Rela**, **Autoriser Rela à rechercher sur le web**. {{ fact:roles.can.workspace.manage }} Tant qu'elle est désactivée, le réglage de chaque membre indique que le propriétaire l'a désactivée |
