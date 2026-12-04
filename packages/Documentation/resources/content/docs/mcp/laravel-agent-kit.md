---
title: Build a CRM agent with Laravel Agent Kit
description: Build a Slack or Telegram sales agent with Laravel Agent Kit that reads Relaticle through the MCP server and asks before each change it makes.
order: 6
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/any-mcp-client]
---

Create a [Laravel Agent Kit](https://laravel.com/php/docs/agent-kit) app, connect its MCP client to Relaticle with a personal access token, and call `requireApproval()` on every write tool. The agent then answers from your Relaticle records in Slack, Telegram or your terminal, and asks you before it changes a record.

You add three things to a new Agent Kit application: a Relaticle client, an agent class and a bot.

## What you need

- PHP 8.4 or higher and Composer, which Agent Kit requires
- An API key for an AI provider. Agent Kit uses OpenAI by default
- A Relaticle workspace where your role may create and update records

---

## Create the application

Create the application with Composer:

```bash
composer create-project laravel/agent-kit sales-agent
```

Then add your provider key to `.env`:

```ini
OPENAI_API_KEY=sk-your-key
```

---

## Create an access token

The agent signs in to Relaticle with a personal access token. One token reaches one workspace, so create it for the workspace the agent should work in.

::::steps
1. In Relaticle, open **Access Tokens** from your avatar menu.
2. Under **Create Access Token**, enter a **Token Name** and choose the **Workspace**.
3. Under **Permissions**, tick **Read**, **Create** and **Update**. Leave **Delete** and the email permissions off.
4. Click **Create** and copy the token from the **Access Token** window. Relaticle shows it once.
::::

A new token has only **Read** ticked. An agent with a read-only token can still answer questions. Every write it tries returns `Invalid ability provided.`

The agent works as the member who created the token, with that member's role. The token expires after the **Expiration** you pick, **180 Days** by default.

Add the token to `.env`:

```ini
MCP_RELATICLE_TOKEN=your-token
```

---

## Add the Relaticle client

`config/mcp.php` lists the MCP servers your application can call. Add Relaticle to its `clients` array:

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

The `except` list keeps the delete tools away from the agent, whatever the token allows.

A self-hosted install serves its MCP server at `/mcp` on its own domain. Point the client there in `.env`:

```ini
MCP_RELATICLE_URL=https://crm.example.com/mcp
```

---

## Write the agent

Create `app/Ai/Agents/SalesAssistant.php`:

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

Two lines in this class decide how safe the agent is.

Relaticle marks every tool that only reads with `readOnlyHint`. The `tools` method runs those tools at once and calls `requireApproval()` on every other tool. Relaticle applies a write from an MCP client as soon as it arrives, so the approval step lives in your application.

`RemembersConversations` stores each conversation. Agent Kit needs it to pause a turn for approval and resume it after the answer.

---

## Register the bot

A bot connects an agent to chat platforms. Register one in `routes/bot.php`:

```php
use App\Ai\Agents\SalesAssistant;
use Laravel\Converse\Facades\Converse;

Converse::agent('sales', SalesAssistant::class)
    ->connections([
        // 'slack', 'telegram',
    ]);
```

Every bot also answers in your terminal, so you can test it before you connect a platform.

---

## Talk to the agent

Start a chat in your terminal:

```bash
php artisan converse:chat sales
```

Ask a question first:

```text
Which companies do we have in the CRM?
```

The terminal prints each tool call, then the reply with a link to each record.

Now ask for a change:

```text
Add Northwind Traders as a company.
```

The agent searches for the company. When it finds none, it asks to create one:

```text
Approval required
Tool  mcp_tools_create-company-tool
name  Northwind Traders
1 Approve
2 Reject
```

Answer `approve`, and the company appears in Relaticle with the agent's reply linking to it. Answer `reject`, and Relaticle receives nothing.

---

## Connect Slack or Telegram

Add the connection to the bot in `routes/bot.php`, then run the setup command for it:

```bash
php artisan converse:setup slack
```

The [Agent Kit guide](https://laravel.com/php/docs/agent-kit) covers the Slack App, the queue worker and deployment. Converse's [tool approvals](https://laravel.com/php/docs/converse#tool-approvals) section describes the approval card on each platform and who may answer it.

---

## Troubleshooting

### Invalid ability provided

The token lacks the permission the tool needs. Open **Access Tokens** from your avatar menu, click **Edit Permissions** (the lock icon) on the token's row, and tick **Create** and **Update**.

### Unauthorized or 401 error

The token is wrong or expired. Create a new one and set `MCP_RELATICLE_TOKEN` again.

---

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Workspaces | The one workspace the token was made for |
| Review before writing | Happens in your application. Relaticle applies a write from an MCP client as soon as it arrives |
| Deletes | Blocked by the `except` list, whatever the token allows |
| Requests | {{ fact:mcp.limits }} MCP tool requests per minute for each user |
| Sign-in | A token only. Relaticle's OAuth sign-in accepts a fixed list of return addresses, so an application on its own domain connects with a token |

The [reference](/developers/mcp/reference) lists every tool the agent can call and the filter language of the list tools.

