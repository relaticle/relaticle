---
title: Agent IA pour CRM avec Laravel MCP et Agent Kit
description: Créez un agent commercial pour Slack ou Telegram avec Laravel Agent Kit. Il lit et met à jour Relaticle via le MCP server et demande avant chaque écriture.
order: 5
updated: "2026-12-03"
source: 425a04376e48
---

[Laravel Agent Kit](https://laravel.com/php/docs/agent-kit) est le kit de démarrage de Laravel pour les agents IA qui travaillent dans Slack, Telegram et GitHub. Ce guide donne votre CRM à l'un de ces agents. L'agent répond aux questions à partir de Relaticle dans un fil de discussion. Il demande une approbation avant de modifier un enregistrement.

Vous ajoutez trois éléments à une nouvelle application Agent Kit : un client Relaticle, une classe d'agent et un bot.

---

## Ce qu'il vous faut

- PHP 8.4 ou supérieur et Composer, requis par Agent Kit
- Une clé d'API d'un fournisseur d'IA. Agent Kit utilise OpenAI par défaut
- Un espace de travail Relaticle où votre rôle peut créer et mettre à jour des enregistrements

---

## Créer l'application

Créez l'application avec Composer :

```bash
composer create-project laravel/agent-kit sales-agent
```

Ajoutez ensuite la clé de votre fournisseur dans `.env` :

```ini
OPENAI_API_KEY=sk-your-key
```

---

## Créer un jeton d'accès

L'agent se connecte à Relaticle avec un jeton d'accès personnel. Un jeton donne accès à un seul espace de travail. Créez-le donc pour l'espace où l'agent doit travailler.

1. Dans Relaticle, ouvrez **Paramètres → Jetons d'accès** depuis le menu de votre avatar.
2. Nommez le jeton et choisissez l'espace de travail.
3. Sous **Autorisations**, cochez **Lire**, **Créer** et **Mettre à jour**. Laissez **Supprimer** et les autorisations d'e-mail décochées.
4. Cliquez sur **Créer** et copiez le jeton. Relaticle ne l'affiche qu'une fois.

Sur un nouveau jeton, seule l'option **Lire** est cochée. Un agent doté d'un jeton en lecture seule peut toujours répondre aux questions. Chaque écriture qu'il tente renvoie `Invalid ability provided.`

L'agent agit en tant que membre ayant créé le jeton, avec le rôle de ce membre. Le jeton expire à la date que vous choisissez, 180 jours plus tard par défaut.

Ajoutez le jeton dans `.env` :

```ini
MCP_RELATICLE_TOKEN=your-token
```

---

## Ajouter le client Relaticle

`config/mcp.php` liste les serveurs MCP que votre application peut appeler. Ajoutez Relaticle à son tableau `clients` :

```php
'relaticle' => [
    'url' => env('MCP_RELATICLE_URL', 'https://mcp.relaticle.com'),
    'token' => env('MCP_RELATICLE_TOKEN'),
    'tools' => [
        'except' => [
            'delete-company-tool',
            'delete-people-tool',
            'delete-opportunity-tool',
            'delete-task-tool',
            'delete-note-tool',
        ],
    ],
],
```

La liste `except` tient les outils de suppression à l'écart de l'agent, quoi que le jeton autorise.

Une installation auto-hébergée sert son MCP server sur `/mcp`, sur son propre domaine. Pointez le client dessus dans `.env` :

```ini
MCP_RELATICLE_URL=https://crm.example.com/mcp
```

---

## Écrire l'agent

Créez `app/Ai/Agents/SalesAssistant.php` :

```php
<?php

namespace App\Ai\Agents;

use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Laravel\Ai\Tools\McpTool;
use Laravel\Mcp\Client\Primitives\Tool as RemoteTool;
use Laravel\Mcp\Facades\Mcp;
use Stringable;

class SalesAssistant implements Agent, Conversational, HasTools
{
    use Promptable, RemembersConversations;

    /**
     * Get the instructions that the agent should follow.
     */
    public function instructions(): Stringable|string
    {
        return <<<'MD'
        You work in this team's chat as its sales assistant. The team's CRM is Relaticle. You read it and change it only through the Relaticle tools.

        - Answer questions about companies, people, opportunities, tasks and notes from tool results. When a search finds nothing, say so.
        - Before you create a record, search for it. When one matches, update it.
        - Every tool that changes the CRM shows the person an approval card with the values you send. Call the tool directly. The card is the confirmation, so a question in text first makes the person confirm twice.
        - Use Relaticle's names for records: company, person, opportunity, task, note.
        - Keep replies short enough to read in a chat thread. Link each record you mention with the `url` from its tool result.
        MD;
    }

    /**
     * Get the tools available to the agent.
     *
     * @return list<Agent|Tool|ProviderTool>
     */
    public function tools(): iterable
    {
        return Mcp::client('relaticle')->tools()
            ->map(function (RemoteTool $tool): McpTool {
                $readsOnly = ($tool->annotations['readOnlyHint'] ?? false) === true;

                return $readsOnly ? new McpTool($tool) : (new McpTool($tool))->requireApproval();
            })
            ->values()
            ->all();
    }
}
```

Deux lignes de cette classe déterminent la sûreté de l'agent.

Relaticle marque avec `readOnlyHint` chaque outil qui ne fait que lire. La méthode `tools` exécute ces outils immédiatement et appelle `requireApproval()` sur tous les autres. Relaticle applique une écriture d'un client MCP dès qu'elle arrive. L'étape d'approbation se trouve donc dans votre application.

`RemembersConversations` enregistre chaque conversation. Agent Kit en a besoin pour suspendre un tour jusqu'à l'approbation et le reprendre après la réponse.

---

## Enregistrer le bot

Un bot relie un agent à des plateformes de discussion. Enregistrez-en un dans `routes/bot.php` :

```php
use App\Ai\Agents\SalesAssistant;
use Laravel\Converse\Facades\Converse;

Converse::agent('sales', SalesAssistant::class)
    ->connections([
        // 'slack', 'telegram',
    ]);
```

Chaque bot répond aussi dans votre terminal. Vous pouvez donc le tester avant de connecter une plateforme.

---

## Parler à l'agent

Lancez une discussion dans votre terminal :

```bash
php artisan converse:chat sales
```

Posez d'abord une question :

```text
Which companies do we have in the CRM?
```

Le terminal affiche chaque appel d'outil, puis la réponse avec un lien vers chaque enregistrement.

Demandez maintenant une modification :

```text
Add Northwind Traders as a company.
```

L'agent cherche l'entreprise. S'il n'en trouve aucune, il demande à en créer une :

```text
Approval required
Tool  mcp_tools_create-company-tool
name  Northwind Traders
1 Approve
2 Reject
```

Répondez `approve` et l'entreprise apparaît dans Relaticle, avec un lien dans la réponse de l'agent. Répondez `reject` et Relaticle ne reçoit rien.

---

## Connecter Slack ou Telegram

Ajoutez la connexion au bot dans `routes/bot.php`, puis exécutez la commande de configuration correspondante :

```bash
php artisan converse:setup slack
```

Le [guide d'Agent Kit](https://laravel.com/php/docs/agent-kit) couvre la Slack App, le queue worker et le déploiement. La section [tool approvals](https://laravel.com/php/docs/converse#tool-approvals) de Converse décrit la carte d'approbation sur chaque plateforme et qui peut y répondre.

---

## Limites

- L'agent n'accède qu'à l'espace de travail pour lequel son jeton a été créé.
- Relaticle autorise 120 requêtes d'outils MCP par minute et par utilisateur.
- La connexion OAuth de Relaticle est destinée aux assistants du [guide du MCP server](/fr/developers/mcp). Une application Laravel sur son propre domaine se connecte avec un jeton.

Le [guide du MCP server](/fr/developers/mcp) liste chaque outil que l'agent peut appeler et le langage de filtres des outils de liste.

---

## Dépannage

### Invalid ability provided

Il manque au jeton l'autorisation dont l'outil a besoin. Ouvrez **Paramètres → Jetons d'accès**, modifiez les autorisations du jeton et cochez **Créer** et **Mettre à jour**.

### Erreur « Unauthorized » ou 401

Le jeton est incorrect ou expiré. Créez-en un nouveau et définissez de nouveau `MCP_RELATICLE_TOKEN`.
