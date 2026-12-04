---
title: Connect an AI agent to the MCP server
description: The Relaticle MCP server lets AI agents read and change the records in one workspace. Agents sign in through the consent screen or use an access token.
order: 1
updated: "2026-12-04"
related: [docs/mcp/reference, help/ai-assistant/connect-claude-or-chatgpt, docs/mcp/any-mcp-client]
---

The Relaticle MCP server at `{{ fact:mcp.url }}` lets an AI agent search, create, update and delete the companies, people, opportunities, tasks and notes of one workspace. Claude, ChatGPT and Claude Code can sign in on Relaticle's consent screen, and a client that can send a header connects with a personal access token.

## Pick your client

| Client | How it signs in | Setup |
|---|---|---|
| Claude, Claude Desktop | Consent screen | [Connect Claude or ChatGPT](/help/ai-assistant/connect-claude-or-chatgpt) |
| ChatGPT | Consent screen | [Connect Claude or ChatGPT](/help/ai-assistant/connect-claude-or-chatgpt) |
| Claude Code | Consent screen or a token | [Add Relaticle to Claude Code](/developers/mcp/claude-code) |
| Cursor | A token | [Add Relaticle to Cursor](/developers/mcp/cursor) |
| VS Code | A token | [Add Relaticle to VS Code](/developers/mcp/vs-code) |
| A Laravel agent for Slack or Telegram | A token | [Build a CRM agent with Laravel Agent Kit](/developers/mcp/laravel-agent-kit) |
| Any other MCP client | A token | [Add Relaticle to any MCP client with a token](/developers/mcp/any-mcp-client) |

The [reference](/developers/mcp/reference) lists every tool, the filter language of the list tools, the schema resources and the troubleshooting steps.

## What an agent can do

- Search across every record type and fetch one record with its relationships
- List, create, update and delete companies, people, opportunities, tasks and notes, including their custom attributes
- Link tasks and notes to companies, people and opportunities
- Read each record type's schema, a summary of the workspace and its recent activity
- Upload a file into a record's rich-text body
- Read, draft and send email, on a connection that was given email access

Writes apply as soon as they arrive. The approval card belongs to Rela, the built-in AI assistant, so an MCP client relies on its own confirmation prompts. A sent email is the one exception: it is held first, and you can cancel it in Relaticle or through the agent. {{ fact:mcp.email }}

## Create a personal access token

A token reaches one workspace and acts as you, with your role in that workspace and the permissions you tick.

::::steps
1. In Relaticle, open your avatar menu and select **Access Tokens**.
2. Under **Create Access Token**, enter a **Token Name** and choose the **Workspace**.
3. Pick an **Expiration**. The default is **180 Days**, and **No Expiration** is also offered.
4. Under **Permissions**, keep **Read** and tick **Create**, **Update** or **Delete** for what the agent should change. Tick **Read email**, **Draft email** or **Send email** only for an agent that handles email.
5. Click **Create**, then copy the token from the **Access Token** window. Relaticle shows it once.
::::

The client sends the token as `Authorization: Bearer YOUR_TOKEN` on every request. A token without email permissions doesn't see the email tools, and a tool the token lacks the permission for returns `Invalid ability provided.` The [reference](/developers/mcp/reference) lists every tool.

## Sign in with OAuth

Clients that support OAuth 2.1 need only the server URL. A request without a token gets HTTP 401 with a `WWW-Authenticate` header whose `resource_metadata` names the server's metadata address. For a server at the domain root, such as `https://mcp.relaticle.com`, that is `/.well-known/oauth-protected-resource`. For a server at `/mcp`, it is `/.well-known/oauth-protected-resource/mcp`. The authorization server metadata is at `/.well-known/oauth-authorization-server` on the same domain in both cases.

- The client registers itself through Dynamic Client Registration (RFC 7591) and uses PKCE with `S256`.
- The sign-in accepts a fixed list of return addresses, which includes Claude, ChatGPT and clients that listen on `localhost`, such as Claude Code. A client outside that list connects with a token.
- A `resource` parameter (RFC 8707) must name this server, or the request is refused with `invalid_target`.
- On the consent screen you pick one workspace and click **Authorize**. To switch workspaces later, revoke the connector and connect again. A paused workspace can't be picked until it is subscribed again.
- The screen lists what the connector may do, and the list follows your role in that workspace. Every tool call checks your role again, so a role change applies to connectors you added earlier.
- Access tokens last 30 days and refresh tokens 90 days. Clients refresh them in the background.

Connectors appear under **Access Tokens**, **AI Connectors**, where **Revoke** cuts their access at once. [Connect Claude or ChatGPT](/help/ai-assistant/connect-claude-or-chatgpt) walks through the consent screen and revoking.

## Self-hosted installs

A self-hosted install serves the MCP server at `/mcp` on its own domain, such as `https://crm.example.com/mcp`. With `MCP_DOMAIN` set, it serves it at the root of that domain instead. Use that URL in place of `https://mcp.relaticle.com` in the code examples on these pages.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Workspaces | One per token or connector |
| Review before writing | None in Relaticle. Changes apply directly |
| Requests | {{ fact:mcp.limits }} MCP tool requests per minute for each user. On Relaticle Cloud, plans with higher API limits raise it by the same factor |
| REST API limits | Don't apply. The MCP server has its own limit |
| Meetings | Not exposed over MCP |
| AI credits | Never spent. Credits are only for Rela |
