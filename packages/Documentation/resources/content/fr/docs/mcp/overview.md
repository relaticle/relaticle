---
title: Connecter un agent IA au MCP server
description: Le MCP server de Relaticle permet aux agents IA de lire et modifier les enregistrements d'un espace de travail, via l'écran de consentement ou un jeton.
order: 1
updated: "2026-12-04"
related: [docs/mcp/reference, help/ai-assistant/connect-claude-or-chatgpt, docs/mcp/any-mcp-client]
source: e732ee3c004a
---

Le MCP server de Relaticle, à `{{ fact:mcp.url }}`, permet à un agent IA de rechercher, créer, mettre à jour et supprimer les entreprises, personnes, opportunités, tâches et notes d'un espace de travail. Claude, ChatGPT et Claude Code peuvent se connecter sur l'écran de consentement de Relaticle, et un client capable d'envoyer un en-tête se connecte avec un jeton d'accès personnel.

## Choisir votre client

| Client | Connexion | Configuration |
|---|---|---|
| Claude, Claude Desktop | Écran de consentement | [Connecter Claude ou ChatGPT](/fr/help/ai-assistant/connect-claude-or-chatgpt) |
| ChatGPT | Écran de consentement | [Connecter Claude ou ChatGPT](/fr/help/ai-assistant/connect-claude-or-chatgpt) |
| Claude Code | Écran de consentement ou jeton | [Ajouter Relaticle à Claude Code](/fr/developers/mcp/claude-code) |
| Cursor | Jeton | [Ajouter Relaticle à Cursor](/fr/developers/mcp/cursor) |
| VS Code | Jeton | [Ajouter Relaticle à VS Code](/fr/developers/mcp/vs-code) |
| Un agent Laravel pour Slack ou Telegram | Jeton | [Créer un agent CRM avec Laravel Agent Kit](/fr/developers/mcp/laravel-agent-kit) |
| Tout autre client MCP | Jeton | [Ajouter Relaticle à un client MCP avec un jeton](/fr/developers/mcp/any-mcp-client) |

La [référence](/fr/developers/mcp/reference) liste chaque outil, le langage de filtre des outils de liste, les ressources de schéma et les étapes de dépannage.

## Ce qu'un agent peut faire

- Rechercher dans tous les types d'enregistrement et récupérer un enregistrement avec ses relations
- Lister, créer, mettre à jour et supprimer des entreprises, personnes, opportunités, tâches et notes, y compris leurs attributs personnalisés
- Lier des tâches et des notes à des entreprises, personnes et opportunités
- Lire le schéma de chaque type d'enregistrement, un résumé de l'espace de travail et son activité récente
- Téléverser un fichier dans le contenu en texte enrichi d'un enregistrement
- Lire, rédiger et envoyer des e-mails, sur une connexion qui a reçu l'accès aux e-mails

Les écritures s'appliquent dès leur arrivée. La carte d'approbation appartient à Rela, l'assistant IA intégré, donc un client MCP compte sur ses propres demandes de confirmation. Un e-mail envoyé est la seule exception : il est d'abord retenu, et vous pouvez l'annuler dans Relaticle ou via l'agent. {{ fact:mcp.email }}

## Créer un jeton d'accès personnel

Un jeton donne accès à un espace de travail et agit en votre nom, avec votre rôle dans cet espace de travail et les autorisations que vous cochez.

::::steps
1. Dans Relaticle, ouvrez le menu de votre avatar et sélectionnez **Jetons d'accès**.
2. Sous **Créer un jeton d'accès**, saisissez un **Nom du jeton** et choisissez l'**Espace de travail**.
3. Choisissez une **Expiration**. La valeur par défaut est **180 jours**, et **Sans expiration** est aussi proposé.
4. Sous **Autorisations**, laissez **Lire** coché et cochez **Créer**, **Mettre à jour** ou **Supprimer** selon ce que l'agent doit modifier. Cochez **Lire les e-mails**, **Rédiger des brouillons d'e-mail** ou **Envoyer des e-mails** uniquement pour un agent qui gère les e-mails.
5. Cliquez sur **Créer**, puis copiez le jeton depuis la fenêtre **Jeton d'accès**. Relaticle ne l'affiche qu'une fois.
::::

Le client envoie le jeton sous la forme `Authorization: Bearer YOUR_TOKEN` à chaque requête. Un jeton sans autorisations d'e-mail ne voit pas les outils d'e-mail, et un outil pour lequel le jeton n'a pas l'autorisation renvoie `Invalid ability provided.` La [référence](/fr/developers/mcp/reference) liste chaque outil.

## Se connecter avec OAuth

Les clients compatibles OAuth 2.1 n'ont besoin que de l'URL du serveur. Une requête sans jeton reçoit une réponse HTTP 401 avec un en-tête `WWW-Authenticate` dont le paramètre `resource_metadata` indique l'adresse des métadonnées du serveur. Pour un serveur à la racine du domaine, comme `https://mcp.relaticle.com`, il s'agit de `/.well-known/oauth-protected-resource`. Pour un serveur sous `/mcp`, c'est `/.well-known/oauth-protected-resource/mcp`. Les métadonnées du serveur d'autorisation se trouvent à `/.well-known/oauth-authorization-server` sur le même domaine dans les deux cas.

- Le client s'enregistre via Dynamic Client Registration (RFC 7591) et utilise PKCE avec `S256`.
- La connexion accepte une liste fixe d'adresses de retour, qui inclut Claude, ChatGPT et les clients qui écoutent sur `localhost`, comme Claude Code. Un client hors de cette liste se connecte avec un jeton.
- Un paramètre `resource` (RFC 8707) doit désigner ce serveur, sinon la requête est refusée avec `invalid_target`.
- Sur l'écran de consentement, vous choisissez un espace de travail et cliquez sur **Autoriser**. Pour changer d'espace de travail plus tard, révoquez le connecteur et reconnectez-le. Un espace de travail en pause ne peut pas être choisi tant qu'il n'est pas de nouveau abonné.
- L'écran liste ce que le connecteur peut faire, et la liste suit votre rôle dans cet espace de travail. Chaque appel d'outil vérifie de nouveau votre rôle, donc un changement de rôle s'applique aux connecteurs ajoutés plus tôt.
- Les jetons d'accès durent 30 jours et les jetons d'actualisation 90 jours. Les clients les renouvellent en arrière-plan.

Les connecteurs apparaissent sous **Jetons d'accès**, **Connecteurs IA**, où **Révoquer** coupe leur accès immédiatement. [Connecter Claude ou ChatGPT](/fr/help/ai-assistant/connect-claude-or-chatgpt) détaille l'écran de consentement et la révocation.

## Installations auto-hébergées

Une installation auto-hébergée sert le MCP server à `/mcp` sur son propre domaine, par exemple `https://crm.example.com/mcp`. Si `MCP_DOMAIN` est défini, elle le sert à la racine de ce domaine. Utilisez cette URL à la place de `https://mcp.relaticle.com` dans les exemples de code de ces pages.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Espaces de travail | Un par jeton ou connecteur |
| Vérification avant écriture | Aucune dans Relaticle. Les changements s'appliquent directement |
| Requêtes | {{ fact:mcp.limits }} requêtes d'outils MCP par minute et par utilisateur. Sur Relaticle Cloud, les offres aux limites d'API plus élevées l'augmentent du même facteur |
| Limites de l'API REST | Ne s'appliquent pas. Le MCP server a sa propre limite |
| Réunions | Non exposées via MCP |
| Crédits IA | Jamais consommés. Les crédits servent uniquement à Rela |
