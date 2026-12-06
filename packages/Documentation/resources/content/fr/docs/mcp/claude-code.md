---
title: Ajouter Relaticle à Claude Code
description: Ajoutez le MCP server de Relaticle à Claude Code en une commande, puis connectez-vous sur l'écran de consentement ou passez un jeton d'accès dans un en-tête.
order: 2
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/cursor]
source: 0aa9762697e3
---

Lancez `claude mcp add relaticle --transport http {{ fact:mcp.url }}`, puis `claude mcp login relaticle` pour vous connecter sur l'écran de consentement de Relaticle et choisir un espace de travail. Pour éviter le navigateur, passez un jeton d'accès personnel dans un en-tête `Authorization` en ajoutant le serveur.

## Se connecter sur l'écran de consentement

::::steps
1. Ajoutez le serveur :

   ```bash
   claude mcp add relaticle --transport http https://mcp.relaticle.com
   ```

   `claude mcp list` affiche maintenant `relaticle` avec `Needs authentication`.
2. Connectez-vous :

   ```bash
   claude mcp login relaticle
   ```

   Votre navigateur ouvre l'écran de consentement de Relaticle, **Autoriser Claude Code (relaticle)**.
3. Choisissez l'espace de travail et cliquez sur **Autoriser**. Le terminal affiche `Authenticated with "relaticle".`
::::

Vous pouvez aussi vous connecter depuis `/mcp` dans une session Claude Code. Claude Code conserve lui-même la connexion, donc sa configuration ne contient que l'URL du serveur. Sur une machine sans navigateur, par exemple en SSH, `claude mcp login relaticle` affiche l'adresse de connexion à la place, et `--no-browser` force ce comportement. Ouvrez l'adresse sur votre machine locale, puis collez à l'invite l'URL de redirection complète affichée dans la barre d'adresse de votre navigateur. Cette étape demande un terminal interactif, donc connectez-vous avec `ssh -t`.

## Utiliser un jeton d'accès personnel

::::steps
1. Créez un jeton pour l'espace de travail, comme le décrit [Créer un jeton d'accès personnel](/fr/developers/mcp#créer-un-jeton-daccès-personnel), avec les autorisations dont l'agent a besoin.
2. Placez-le dans une variable d'environnement, par exemple dans le profil de votre shell :

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. Ajoutez le serveur avec un en-tête qui lit la variable. Les guillemets simples gardent `${RELATICLE_TOKEN}` tel quel, donc Claude Code lit le jeton à chaque connexion :

   ```bash
   claude mcp add relaticle --transport http https://mcp.relaticle.com \
     --header 'Authorization: Bearer ${RELATICLE_TOKEN}'
   ```

4. Lancez `claude mcp list`. Il affiche `relaticle: {{ fact:mcp.url }} (HTTP) - ✔ Connected`.
::::

Si la variable n'est pas définie, `claude mcp list` avertit `Missing environment variables: RELATICLE_TOKEN`. Si le jeton est incorrect ou expiré, il affiche `Server rejected the configured Authorization header (HTTP 401)`. Avec un en-tête défini, Claude Code ne se rabat pas sur l'écran de consentement.

## Choisir où le serveur est enregistré

| Portée | Option | Chargé dans | Enregistré dans |
|---|---|---|---|
| Local | aucune, par défaut | Ce projet, pour vous seul | `~/.claude.json` |
| Project | `--scope project` | Ce projet, pour tous ceux qui le clonent | `.mcp.json` à la racine du dépôt |
| User | `--scope user` | Tous vos projets | `~/.claude.json` |

Un serveur dans `.mcp.json` reste en `Pending approval` jusqu'à ce que chaque personne l'approuve dans une session Claude Code. Gardez le jeton dans la variable d'environnement, jamais dans le fichier : un jeton saisi dans l'en-tête est enregistré en clair.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Espaces de travail | Un par connexion ou jeton. Pour un deuxième espace de travail, ajoutez de nouveau le serveur sous un autre nom avec un jeton pour cet espace de travail |
| Vérification avant écriture | Aucune dans Relaticle. Les changements s'appliquent dès que Claude Code appelle un outil |
| Autorisations du jeton | Un outil pour lequel le jeton n'a pas l'autorisation renvoie `Invalid ability provided.` |
| Requêtes | {{ fact:mcp.limits }} requêtes d'outils MCP par minute et par utilisateur |
| Installations auto-hébergées | Utilisez l'URL de votre installation, par exemple `https://crm.example.com/mcp` |
