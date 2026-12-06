---
title: Ajouter Relaticle à VS Code
description: Ajoutez le MCP server de Relaticle à VS Code pour Copilot, avec un en-tête qui lit votre jeton d'accès personnel depuis une variable d'environnement.
order: 4
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/cursor]
source: 22547f403835
---

Dans VS Code, lancez **MCP: Add Server**, choisissez **HTTP**, saisissez `{{ fact:mcp.url }}` et enregistrez dans **Copilot Global**, puis ajoutez un en-tête `Authorization` qui lit un jeton d'accès personnel depuis votre environnement. Copilot peut ensuite utiliser les outils de Relaticle dans tout projet que vous ouvrez sur cette machine.

## Ajouter le serveur

::::steps
1. Créez un jeton pour l'espace de travail, comme le décrit [Créer un jeton d'accès personnel](/fr/developers/mcp#créer-un-jeton-daccès-personnel), avec les autorisations dont l'agent a besoin.
2. Placez-le dans une variable d'environnement sur la machine qui exécute VS Code, par exemple dans le profil de votre shell :

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. Dans la vue de chat, sélectionnez **Copilot** dans la liste déroulante **Session Target**.
4. Ouvrez la palette de commandes et lancez **MCP: Add Server**. Choisissez **HTTP** et saisissez `{{ fact:mcp.url }}`.
5. Saisissez `relaticle` comme identifiant du serveur, puis sélectionnez **Global** et **Copilot Global**. Si **Copilot Global** n'est pas proposé, vérifiez les [exigences du harness Copilot](https://code.visualstudio.com/docs/agents/run/agent-harnesses#_copilot) : vous devez être connecté à GitHub avec un accès à Copilot, et une stratégie d'organisation peut restreindre cette option.
6. Dans le formulaire de configuration du serveur, ajoutez l'en-tête `Authorization` avec la valeur `Bearer ${RELATICLE_TOKEN}`. Approuvez le serveur quand VS Code vous demande si vous lui faites confiance.
::::

L'entrée enregistrée dans `~/.copilot/mcp-config.json` ressemble à ceci :

```json
{
  "mcpServers": {
    "relaticle": {
      "type": "http",
      "url": "https://mcp.relaticle.com",
      "headers": {
        "Authorization": "Bearer ${RELATICLE_TOKEN}"
      },
      "tools": ["*"]
    }
  }
}
```

`"tools": ["*"]` rend chaque outil de Relaticle disponible, et Copilot demande toujours avant d'en exécuter un. Pour vérifier la connexion, demandez à Copilot quelque chose auquel seul Relaticle peut répondre, comme « utilise Relaticle pour lister mes entreprises », puis dépliez l'appel d'outil dans la réponse.

## Partager le serveur avec un workspace

Pour que tous ceux qui ouvrent un dépôt aient le même serveur, placez la même entrée `mcpServers` dans `.mcp.json` à la racine du workspace et commitez-la. Chaque personne définit `RELATICLE_TOKEN` avec son propre jeton. VS Code propose ce fichier dans **MCP: Add Server** tant que le paramètre `chat.mcp.workspaceRootConfig.enabled` est activé.

## Limites et ce qui n'est pas possible

| Limite | Détail |
|---|---|
| Espaces de travail | Un par jeton. Ajoutez une deuxième entrée avec un autre nom et un autre jeton pour un autre espace de travail |
| Vérification avant écriture | Aucune dans Relaticle. Les changements s'appliquent dès que Copilot appelle un outil |
| Autorisations du jeton | Un outil pour lequel le jeton n'a pas l'autorisation renvoie `Invalid ability provided.` |
| Requêtes | {{ fact:mcp.limits }} requêtes d'outils MCP par minute et par utilisateur |
| Format de variable | Écrivez `${RELATICLE_TOKEN}` avec des accolades. VS Code lit un `$RELATICLE_TOKEN` sans accolades comme du texte |
| Anciennes configurations | `.vscode/mcp.json` avec un objet `servers` relève du Local harness de VS Code, que VS Code supprime en février 2027 |
| Installations auto-hébergées | Utilisez l'URL de votre installation, par exemple `https://crm.example.com/mcp` |
