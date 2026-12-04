---
title: Connect Claude or ChatGPT to Relaticle
description: Set up an AI connector to Relaticle with OAuth. This guide explains access and why MCP clients write directly to records.
order: 5
updated: "2026-10-05"
related: [docs/mcp/overview, help/ai-assistant/ask-questions-about-your-data, help/ai-assistant/ai-credits-and-limits]
---

The assistants you already use, Claude and ChatGPT, can work with your
Relaticle data directly. You install the Relaticle plugin in ChatGPT, or add
Relaticle as a **connector** in Claude, approve access once, and from then on
you can ask your assistant about your pipeline, or have it create and update
records, from its own chat.

No code, no API keys: the whole setup is a consent screen.

## Connect it

1. Add Relaticle to your assistant:
   - **ChatGPT:** open the
     [Relaticle plugin](https://chatgpt.com/plugins/plugin_asdk_app_6a92c3af04a0819180ed6652ebe09961)
     in ChatGPT's plugin directory and click **Install plugin**.
   - **Claude:** in **Settings → Connectors**, add a custom connector with
     the URL `https://mcp.relaticle.com`.
2. The assistant sends you to Relaticle to sign in, if you aren't already.
3. Approve access and **pick the workspace** the connector may use.
4. That's it. Ask your assistant something: "what's in my pipeline this
   month?" In ChatGPT, start the message with **@Relaticle**.

The connector acts as **you**, inside **that one workspace**: it can do what
you can do there, and nothing else. To point an assistant at a different
workspace, revoke the connector and connect again.

## What your assistant can do

Search and read companies, people, opportunities, tasks, and notes; create,
update, and delete them; attach tasks and notes to records; and read your
workspace's custom attributes so its answers use your real schema.

One thing to know: changes made through a connector are applied directly.
The review card you get in Relaticle's own built-in chat doesn't exist here,
so rely on your assistant's own confirmation prompts before it acts.
Connector activity never spends your workspace's
[AI credits](/help/ai-assistant/ai-credits-and-limits), which are only for
Rela, the built-in assistant.

## See and revoke connections

Open **Settings → Access Tokens** from your avatar menu. The
**AI Connectors** section lists every assistant connected to your
workspaces, which workspace each is bound to, and how many active tokens it
holds. **Revoke** cuts an assistant's access immediately and stops any email
it queued that has not gone out. You can always connect it again later.

![The AI Connectors list showing Claude and ChatGPT bound to a workspace, with active token counts and a revoke button per row](/help-assets/ai-assistant/connect-claude-or-chatgpt-1.png)

## Good to know

- Works with an active Relaticle Cloud workspace. A paused workspace can't
  be selected on the consent screen until it's subscribed again.
- Claude and ChatGPT are the assistants with a built-in connector flow
  today, but the server speaks the open MCP standard, so any other
  MCP-capable tool can use the same URL with a personal access token, the
  way developers connect Cursor (see the
  [MCP Server guide](/developers/mcp)).
- Self-hosted installs include the same connector server on your own domain.
  The [MCP Server guide](/developers/mcp) covers the setup.
- Access renews itself in the background; you only see the consent screen
  again if you revoke and reconnect.
