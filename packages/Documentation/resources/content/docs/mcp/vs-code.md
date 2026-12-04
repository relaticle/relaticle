---
title: Add Relaticle to VS Code
description: Add the Relaticle MCP server to VS Code for Copilot, with a header that reads your personal access token from an environment variable on your machine.
order: 4
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/cursor]
---

In VS Code, run **MCP: Add Server**, choose **HTTP**, enter `{{ fact:mcp.url }}` and save it to **Copilot Global**, then add an `Authorization` header that reads a personal access token from your environment. Copilot can then use Relaticle's tools in any project you open on that machine.

## Add the server

::::steps
1. Create a token for the workspace, as [Create a personal access token](/developers/mcp#create-a-personal-access-token) describes, with the permissions the agent needs.
2. Put it in an environment variable on the machine that runs VS Code, for example in your shell profile:

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. In the chat view, select **Copilot** in the **Session Target** dropdown.
4. Open the Command Palette and run **MCP: Add Server**. Choose **HTTP** and enter `{{ fact:mcp.url }}`.
5. Enter `relaticle` as the server ID, then select **Global** and **Copilot Global**. If **Copilot Global** isn't offered, check the [Copilot harness requirements](https://code.visualstudio.com/docs/agents/run/agent-harnesses#_copilot): you need to be signed in to GitHub with Copilot access, and an organization policy can restrict it.
6. In the server's configuration form, add the header `Authorization` with the value `Bearer ${RELATICLE_TOKEN}`. Approve the server when VS Code asks you to trust it.
::::

The saved entry in `~/.copilot/mcp-config.json` looks like this:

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

`"tools": ["*"]` makes every Relaticle tool available, and Copilot still asks before it runs one. To check the connection, ask Copilot something only Relaticle can answer, such as "use Relaticle to list my companies", and expand the tool call in the reply.

## Share the server with a workspace

To give everyone who opens a repository the same server, put the same `mcpServers` entry in `.mcp.json` at the workspace root and commit it. Each person sets `RELATICLE_TOKEN` with a token of their own. VS Code offers this file in **MCP: Add Server** while the `chat.mcp.workspaceRootConfig.enabled` setting is on.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Workspaces | One per token. Add a second entry with another name and token to reach another workspace |
| Review before writing | None in Relaticle. Changes apply as soon as Copilot calls a tool |
| Token permissions | A tool the token lacks the permission for returns `Invalid ability provided.` |
| Requests | {{ fact:mcp.limits }} MCP tool requests per minute for each user |
| Variable format | Write `${RELATICLE_TOKEN}` with braces. VS Code reads a bare `$RELATICLE_TOKEN` as plain text |
| Older setups | `.vscode/mcp.json` with a `servers` object belongs to VS Code's Local harness, which VS Code removes in February 2027 |
| Self-hosted installs | Use your install's URL, such as `https://crm.example.com/mcp` |
