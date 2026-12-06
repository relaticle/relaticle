---
title: Add Relaticle to Cursor
description: Add the Relaticle MCP server to Cursor in .cursor/mcp.json with a header that reads your personal access token from an environment variable.
order: 3
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/vs-code]
---

Add Relaticle to `.cursor/mcp.json` with the URL `{{ fact:mcp.url }}` and an `Authorization` header that reads a personal access token from your environment. Cursor loads Relaticle's tools once you approve the new server.

## Add the server

::::steps
1. Create a token for the workspace, as [Create a personal access token](/developers/mcp#create-a-personal-access-token) describes, with the permissions the agent needs.
2. Put it in an environment variable in your shell profile, so Cursor can read it:

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. Create `.cursor/mcp.json` in your project, or `~/.cursor/mcp.json` to use Relaticle in every project:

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

4. Approve the server when Cursor asks. From the terminal, `cursor-agent mcp enable relaticle` approves it.
5. Check the connection with `cursor-agent mcp list`. It shows `relaticle: ready`, and `cursor-agent mcp list-tools relaticle` lists the tools.
::::

Cursor resolves `${env:NAME}` in `url` and `headers`. A remote server can't read an `envFile`, so the variable has to be set in the environment Cursor starts from. When the token is wrong or expired, `cursor-agent mcp list` shows `relaticle: requires_authentication`.

## Sign in from the Cursor CLI

The Cursor CLI can sign in on Relaticle's consent screen instead of using a token. Leave out `headers`, then run `cursor-agent mcp login relaticle`. The browser opens **Authorize Cursor**, where you pick the workspace and click **Authorize**.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Workspaces | One per token or sign-in. Add a second entry with another name and token to reach another workspace |
| Review before writing | None in Relaticle. Changes apply as soon as Cursor calls a tool |
| Token permissions | A tool the token lacks the permission for returns `Invalid ability provided.` |
| Requests | {{ fact:mcp.limits }} MCP tool requests per minute for each user |
| Shared projects | Keep the token in the environment variable. A token written into `.cursor/mcp.json` travels with the file |
| Self-hosted installs | Use your install's URL, such as `https://crm.example.com/mcp` |
