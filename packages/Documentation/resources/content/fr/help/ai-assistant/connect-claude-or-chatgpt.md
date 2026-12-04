---
title: Connecter Claude ou ChatGPT à Relaticle
description: Ajoutez Relaticle à Claude ou ChatGPT, autorisez un espace de travail sur l'écran de consentement, et votre assistant peut lire et modifier vos enregistrements.
order: 5
updated: "2026-12-04"
related: [docs/mcp/overview, help/ai-assistant/ask-questions-about-your-data, help/ai-assistant/ai-credits-and-limits]
source: 46468a1b378b
---

Ajoutez Relaticle à Claude comme connecteur personnalisé à l'adresse `https://mcp.relaticle.com`, ou installez le plugin Relaticle dans ChatGPT, puis autorisez un espace de travail sur l'écran de consentement de Relaticle. Le connecteur agit en votre nom dans cet espace de travail et modifie les enregistrements directement, sans carte d'approbation, et il ne consomme jamais de crédits IA.

## Claude et Claude Desktop

Claude sur le web et l'application Claude Desktop partagent les mêmes connecteurs.

::::steps
1. Dans Claude, ouvrez le **Connectors directory**, sélectionnez **Add**, puis **Add custom connector**.
2. Saisissez `Relaticle` comme nom et `https://mcp.relaticle.com` comme URL. Cliquez sur **Continue**, puis sur **Add**.
3. Cliquez sur **Connect**. Claude ouvre l'écran de consentement de Relaticle, où vous vous connectez si ce n'est pas déjà fait.
4. Si vous appartenez à plusieurs espaces de travail, choisissez-en d'abord un sous **Quel espace de travail ?**, puis cliquez sur **Autoriser**.
::::

Avec une offre Team ou Enterprise de Claude, un propriétaire ajoute le connecteur dans **Organization settings > Connectors**, puis chaque membre clique sur **Connect**. Le fichier `claude_desktop_config.json` de Claude Desktop sert aux serveurs locaux, ajoutez donc Relaticle comme connecteur, comme le décrit le guide d'Anthropic pour [ajouter un connecteur par URL](https://claude.com/docs/connectors/custom/add-unlisted).

## ChatGPT

::::steps
1. Ouvrez le [plugin Relaticle](https://chatgpt.com/plugins/plugin_asdk_app_6a92c3af04a0819180ed6652ebe09961) et cliquez sur **Install plugin**. Il se trouve aussi dans **Settings > Plugins** de ChatGPT.
2. Cliquez sur **Connect**. ChatGPT ouvre l'écran de consentement de Relaticle, où vous vous connectez si ce n'est pas déjà fait.
3. Si vous appartenez à plusieurs espaces de travail, choisissez-en d'abord un sous **Quel espace de travail ?**, puis cliquez sur **Autoriser**.
4. Dans un chat, mentionnez **@Relaticle** ou choisissez-le depuis **+**, puis posez votre question, par exemple « qu'y a-t-il dans mon pipeline ce mois-ci ? ».
::::

## Ce que l'écran de consentement accorde

L'écran liste ce que le connecteur pourra faire, et la liste suit votre rôle dans l'espace de travail choisi : lire et rechercher des enregistrements, les créer, les mettre à jour et les supprimer et, quand l'e-mail est activé, lire, rédiger et envoyer des e-mails. Il n'a accès ni à vos autres espaces de travail, ni aux membres de l'espace de travail, ni à la facturation, ni aux paramètres de votre compte.

## Voir et révoquer les connexions

::::steps
1. Ouvrez **Jetons d'accès** depuis le menu de votre avatar.
2. Trouvez l'assistant sous **Connecteurs IA**. Chaque ligne indique l'espace de travail auquel il est lié et ses jetons actifs.
3. Cliquez sur **Révoquer**, puis sur **Confirmer**.
::::

![La liste des connecteurs IA avec Claude et ChatGPT liés à Paying Workspace, un jeton actif chacun et un bouton de révocation par ligne](/help-assets/ai-assistant/connect-claude-or-chatgpt-1.png)

La révocation coupe l'accès de l'assistant immédiatement. Les e-mails qu'il a mis en file d'attente et qui ne sont pas encore partis passent dans la boîte d'envoi sous **Échoués**, où vous pouvez les envoyer vous-même avec **Réessayer**. Vous pouvez le reconnecter à tout moment.

## Limites et ce qu'il ne peut pas faire

| Limite | Détail |
|---|---|
| Espaces de travail | Un par connecteur. Pour changer, révoquez-le et reconnectez-le |
| Espaces de travail en pause | Impossible de les choisir sur l'écran de consentement tant que l'espace de travail n'a pas repris un abonnement |
| Vérification avant écriture | Aucune dans Relaticle. Les modifications s'appliquent directement, fiez-vous donc aux confirmations de votre assistant |
| Crédits IA | Jamais consommés. Les crédits sont réservés à Rela, l'assistant IA intégré |
| Rester connecté | L'accès se renouvelle en arrière-plan. Vous ne revoyez l'écran de consentement qu'après avoir révoqué puis reconnecté, ou après une longue période sans utilisation |
| Autres outils d'IA | Tout client du MCP server peut utiliser la même URL, avec un jeton d'accès personnel s'il n'a pas ce parcours de connexion. Le [guide du MCP server](/fr/developers/mcp) les couvre, ainsi que les installations auto-hébergées |
