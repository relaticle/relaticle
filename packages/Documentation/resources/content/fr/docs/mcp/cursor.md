---
title: Ajouter Relaticle à Cursor
description: Ajoutez le MCP server de Relaticle à Cursor dans .cursor/mcp.json, avec un en-tête qui lit votre jeton d'accès personnel depuis une variable d'environnement.
order: 3
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/vs-code]
source: fc2cc02078cb
---

Ajoutez Relaticle à `.cursor/mcp.json` avec l'URL `{{ fact:mcp.url }}` et un en-tête `Authorization` qui lit un jeton d'accès personnel depuis votre environnement. Cursor charge les outils de Relaticle dès que vous approuvez le nouveau serveur.

## Ajouter le serveur

::::steps
1. Créez un jeton pour l'espace de travail, comme le décrit [Créer un jeton d'accès personnel](/fr/developers/mcp#créer-un-jeton-daccès-personnel), avec les autorisations dont l'agent a besoin.
2. Placez-le dans une variable d'environnement dans le profil de votre shell, pour que Cursor puisse le lire :

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. Créez `.cursor/mcp.json` dans votre projet, ou `~/.cursor/mcp.json` pour utiliser Relaticle dans tous vos projets :

   ```json
   {
     "mcpServers": {
       "relaticle": {
         "url": "https://mcp.relaticle.com",
         "headers": {
           "Authorization": "Bearer ${env:RELATICLE_TOKEN}"
         }
       }
     }
   }
   ```

4. Approuvez le serveur quand Cursor le demande. Depuis le terminal, `cursor-agent mcp enable relaticle` l'approuve.
5. Vérifiez la connexion avec `cursor-agent mcp list`. Il affiche `relaticle: ready`, et `cursor-agent mcp list-tools relaticle` liste les outils.
::::

Cursor résout `${env:NAME}` dans `url` et `headers`. Un serveur distant ne peut pas lire un `envFile`, donc la variable doit être définie dans l'environnement depuis lequel Cursor démarre. Si le jeton est incorrect ou expiré, `cursor-agent mcp list` affiche `relaticle: requires_authentication`.

## Se connecter depuis la CLI de Cursor

La CLI de Cursor peut se connecter sur l'écran de consentement de Relaticle au lieu d'utiliser un jeton. Retirez `headers`, puis lancez `cursor-agent mcp login relaticle`. Le navigateur ouvre **Autoriser Cursor**, où vous choisissez l'espace de travail et cliquez sur **Autoriser**.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Espaces de travail | Un par jeton ou connexion. Ajoutez une deuxième entrée avec un autre nom et un autre jeton pour un autre espace de travail |
| Vérification avant écriture | Aucune dans Relaticle. Les changements s'appliquent dès que Cursor appelle un outil |
| Autorisations du jeton | Un outil pour lequel le jeton n'a pas l'autorisation renvoie `Invalid ability provided.` |
| Requêtes | {{ fact:mcp.limits }} requêtes d'outils MCP par minute et par utilisateur |
| Projets partagés | Gardez le jeton dans la variable d'environnement. Un jeton écrit dans `.cursor/mcp.json` est transmis avec le fichier |
| Installations auto-hébergées | Utilisez l'URL de votre installation, par exemple `https://crm.example.com/mcp` |
