---
title: Add Relaticle to any MCP client with a token
description: Connect any MCP client to Relaticle over Streamable HTTP by sending a personal access token as a bearer token, then test the connection with curl.
order: 5
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/rest-api/overview]
---

Point the client at `https://mcp.relaticle.com` over Streamable HTTP and send a personal access token as `Authorization: Bearer YOUR_TOKEN` on every request. The token reaches the one workspace you chose when you created it, with the permissions you ticked.

## Connection settings

| Setting | Value |
|---|---|
| URL | `https://mcp.relaticle.com`, or `/mcp` on your own domain for a self-hosted install |
| Transport | Streamable HTTP. Some clients call it `http` or `streamable-http` |
| Header | `Authorization: Bearer YOUR_TOKEN` |
| Sessions | None needed. Each request stands on its own |

## Connect and test

::::steps
1. Create a token for the workspace, as [Create a personal access token](/developers/mcp#create-a-personal-access-token) describes, with the permissions the agent needs.
2. Enter the URL and the header in your client's MCP settings. Keep the token in an environment variable or the client's secret store, not in a shared file.
3. Test the token from a terminal. This request lists the tools it can reach:

   ```bash
   curl https://mcp.relaticle.com \
     -H 'Content-Type: application/json' \
     -H 'Accept: application/json, text/event-stream' \
     -H "Authorization: Bearer $RELATICLE_TOKEN" \
     -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
   ```

4. Read the reply. A working token returns a `tools` list, {{ fact:mcp.tool_count_without_email }} tools long for a token without email permissions.
::::

A wrong, expired or deleted token returns HTTP 401 with `{"message":"Unauthenticated."}` and a `WWW-Authenticate` header that points to the server's OAuth metadata. A tool the token lacks the permission for returns `Invalid ability provided.` as an error result.

## Clients that only sign in with OAuth

A client that can't send a header needs Relaticle's OAuth sign-in instead. It works when the client supports Dynamic Client Registration and returns to an address Relaticle accepts, such as `localhost`. [Sign in with OAuth](/developers/mcp#sign-in-with-oauth) lists the details.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Workspaces | One per token |
| Token lifetime | You pick 1 day to 1 year, or no expiration. The default is 180 days |
| Review before writing | None in Relaticle. Changes apply as soon as the client calls a tool |
| Requests | 120 MCP tool requests per minute for each user |
| Transports | Streamable HTTP only. Relaticle runs no local stdio server |
