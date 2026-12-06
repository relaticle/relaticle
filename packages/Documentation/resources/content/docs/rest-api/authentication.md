---
title: Authenticate REST API requests
description: Send a personal access token as a bearer token on every REST API request. The token reaches one workspace, with the permissions you ticked.
order: 2
updated: "2026-12-06"
related: [docs/rest-api/overview, docs/rest-api/errors, docs/mcp/any-mcp-client]
---

Send a personal access token on every REST API request as `Authorization: Bearer YOUR_TOKEN`. The token reaches the one workspace you chose when you created it, and only the endpoints its permissions allow.

:::who
Every member of a workspace can create a token for it, and the token acts with that member's role. The form offers **Create**, **Update** and **Delete** only to a role that may change records. {{ fact:roles.can.records.create }}
:::

## Create a token

The same token works for the REST API and the [MCP server](/developers/mcp).

::::steps
1. In Relaticle, open your avatar menu and select **Access Tokens**.
2. Under **Create Access Token**, enter a **Token Name** and choose the **Workspace**.
3. Pick an **Expiration**. The default is **180 Days**, and **No Expiration** is also offered.
4. Under **Permissions**, keep **Read** and tick **Create**, **Update** or **Delete** for the writes your integration makes. Tick **Read email**, **Draft email** or **Send email** only for an MCP agent that handles email.
5. Click **Create**, then copy the token from the **Access Token** window. Relaticle shows it once.
::::

## Test the authentication

Check the token with `GET /v1/user`, which returns the member it acts as:

```bash
curl https://api.relaticle.com/v1/user \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

A working token returns `200` with your name and email. A missing, wrong, expired or deleted token returns `401` with `{"message":"Unauthenticated."}`. Keep the token in an environment variable or a secret store, never in code you share.

## Access token permissions

Each endpoint needs a permission, which mostly follows the HTTP method. A token without it gets `403` with `{"message":"Invalid ability provided."}`.

| Permission | Allows |
|---|---|
| **Read** | `GET` requests, and the `POST /v1/{resource}/query` filter endpoints |
| **Create** | `POST` requests that create a record |
| **Update** | `PUT` and `PATCH` requests |
| **Delete** | `DELETE` requests |

An upsert, `POST /v1/people/upsert` or `POST /v1/companies/upsert`, needs both **Create** and **Update**. The three email permissions, **Read email**, **Draft email** and **Send email**, apply to the [MCP server](/developers/mcp) only, because the REST API has no email endpoint.

## Manage your tokens

**Manage Access Tokens**, below the form, lists each token with its workspace, permissions, expiry and when it was last used. Each row has two buttons:

- The lock button, **Edit Permissions**, opens the token's permissions. Tick or untick them and click **Submit**. The change applies to the next request.
- The delete button, then **Delete** in the confirmation, revokes the token at once.

A token's workspace and expiry can't change. Create a new token and delete the old one instead.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Workspaces | One per token. A member of several workspaces creates one token for each |
| Expiration | 1 day to 1 year, or no expiration. The default is 180 days |
| Shown once | Relaticle stores only a hash. A lost token is replaced, not recovered |
| Role | The token never does more than your role allows. A role change applies to existing tokens |
| Leaving a workspace | Its tokens stop working with `403` |
