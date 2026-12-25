---
title: Connect Claude or ChatGPT to Relaticle
description: Add Relaticle to Claude or ChatGPT, approve one workspace on the consent screen, and your assistant can read and change your CRM records.
order: 5
updated: "2026-12-25"
related: [docs/mcp/overview, help/ai-assistant/ask-questions-about-your-data, help/ai-assistant/ai-credits-and-limits]
---

Add Relaticle to Claude as a custom connector at `{{ fact:mcp.url }}`, or add it to ChatGPT, then authorize one workspace on Relaticle's consent screen. The connector acts as you in that workspace and changes records directly, with no approval card, and it never spends AI credits.

## Claude and Claude Desktop

Claude on the web and the Claude Desktop app share the same connectors.

::::steps
1. In Claude, open the **Connectors directory**, select **Add**, then **Add custom connector**.
2. Enter `Relaticle` as the name and `{{ fact:mcp.url }}` as the URL. Click **Continue**, then **Add**.
3. Click **Connect**. Claude opens Relaticle's consent screen, where you sign in if you aren't already.
4. If you belong to several workspaces, pick one under **Which workspace?** first. Then click **Authorize**.
::::

On a Team or Enterprise plan, an Owner adds the connector in **Organization settings > Connectors**, and each member then clicks **Connect**. Claude Desktop's `claude_desktop_config.json` is for local servers, so add Relaticle as a connector instead, as Anthropic's guide to [adding a connector by URL](https://claude.com/docs/connectors/custom/add-unlisted) describes.

## ChatGPT

::::steps
1. {{ fact:mcp.chatgpt_install }}
2. Click **Connect**. ChatGPT opens Relaticle's consent screen, where you sign in if you aren't already.
3. If you belong to several workspaces, pick one under **Which workspace?** first. Then click **Authorize**.
4. In a chat, mention **@Relaticle** or pick it from **+**, then ask, for example "what's in my pipeline this month?".
::::

## What the consent screen grants

The screen lists what the connector will be able to do, and the list follows your role in the workspace you pick: read and search records, create, update and delete them, and, where email is on, read, draft and send email. It can't reach your other workspaces, workspace members, billing or account settings.

## See and revoke connections

::::steps
1. Open **Access Tokens** from your avatar menu.
2. Find the assistant under **AI Connectors**. Each row shows the workspace it is bound to and its active tokens.
3. Click **Revoke**, then **Confirm**.
::::

![The AI Connectors list with Claude and ChatGPT both bound to Northwind, one active token each and a revoke button per row](/help-assets/ai-assistant/connect-claude-or-chatgpt-1.png)

Revoking cuts the assistant's access at once. Emails it queued that have not gone out move to the outbox under **Failed**, where you can send them yourself with **Retry**. You can connect again at any time.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Workspaces | One per connector. To switch, revoke it and connect again |
| Paused workspaces | Can't be picked on the consent screen until the workspace is subscribed again |
| Review before writing | None in Relaticle. Changes apply directly, so rely on your assistant's own confirmation prompts |
| AI credits | Your assistant spends none. An [AI text in a sequence](/help/sequences/create-a-sequence#let-ai-write-a-part-of-the-email) uses 1 credit, even when your assistant enrolled the person |
| Staying signed in | Access renews in the background. You see the consent screen again only after you revoke and reconnect, or after {{ fact:mcp.refresh_token_days }} days without use |
| Other AI tools | Any client of the MCP server can use the same URL, with a personal access token if it lacks this sign-in flow. See [Add Relaticle to Claude Code](/developers/mcp/claude-code), [Add Relaticle to Cursor](/developers/mcp/cursor), [Add Relaticle to VS Code](/developers/mcp/vs-code) and [Add Relaticle to any MCP client with a token](/developers/mcp/any-mcp-client). The [MCP server guide](/developers/mcp) covers self-hosted installs |
