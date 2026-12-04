---
title: Ajouter Relaticle à un client MCP avec un jeton
description: Connectez un client MCP à Relaticle en Streamable HTTP en envoyant un jeton d'accès personnel comme jeton bearer, puis testez la connexion avec curl.
order: 5
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/rest-api/overview]
source: 5a42312ed38a
---

Pointez le client vers `https://mcp.relaticle.com` en Streamable HTTP et envoyez un jeton d'accès personnel sous la forme `Authorization: Bearer YOUR_TOKEN` à chaque requête. Le jeton donne accès au seul espace de travail choisi à sa création, avec les autorisations que vous avez cochées.

## Paramètres de connexion

| Paramètre | Valeur |
|---|---|
| URL | `https://mcp.relaticle.com`, ou `/mcp` sur votre propre domaine pour une installation auto-hébergée |
| Transport | Streamable HTTP. Certains clients l'appellent `http` ou `streamable-http` |
| En-tête | `Authorization: Bearer YOUR_TOKEN` |
| Sessions | Inutiles. Chaque requête est indépendante |

## Se connecter et tester

::::steps
1. Créez un jeton pour l'espace de travail, comme le décrit [Créer un jeton d'accès personnel](/fr/developers/mcp#créer-un-jeton-daccès-personnel), avec les autorisations dont l'agent a besoin.
2. Saisissez l'URL et l'en-tête dans les paramètres MCP de votre client. Gardez le jeton dans une variable d'environnement ou le coffre à secrets du client, pas dans un fichier partagé.
3. Testez le jeton depuis un terminal. Cette requête liste les outils auxquels il a accès :

   ```bash
   curl https://mcp.relaticle.com \
     -H 'Content-Type: application/json' \
     -H 'Accept: application/json, text/event-stream' \
     -H "Authorization: Bearer $RELATICLE_TOKEN" \
     -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
   ```

4. Lisez la réponse. Un jeton valide renvoie une liste `tools`, de {{ fact:mcp.tool_count_without_email }} outils pour un jeton sans autorisations d'e-mail.
::::

Un jeton incorrect, expiré ou supprimé renvoie HTTP 401 avec `{"message":"Unauthenticated."}` et un en-tête `WWW-Authenticate` qui pointe vers les métadonnées OAuth du serveur. Un outil pour lequel le jeton n'a pas l'autorisation renvoie `Invalid ability provided.` comme résultat d'erreur.

## Clients qui se connectent uniquement par OAuth

Un client qui ne peut pas envoyer d'en-tête a besoin de la connexion OAuth de Relaticle. Elle fonctionne quand le client prend en charge Dynamic Client Registration et revient à une adresse que Relaticle accepte, comme `localhost`. [Se connecter avec OAuth](/fr/developers/mcp#se-connecter-avec-oauth) donne les détails.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Espaces de travail | Un par jeton |
| Durée de vie du jeton | Vous choisissez de 1 jour à 1 an, ou sans expiration. La valeur par défaut est 180 jours |
| Vérification avant écriture | Aucune dans Relaticle. Les changements s'appliquent dès que le client appelle un outil |
| Requêtes | 120 requêtes d'outils MCP par minute et par utilisateur |
| Transports | Streamable HTTP uniquement. Relaticle ne fait tourner aucun serveur stdio local |
