---
title: Add Relaticle to Claude Code
description: Add the Relaticle MCP server to Claude Code with one command, then sign in on the consent screen or pass a personal access token in a header.
order: 2
updated: "2026-12-04"
related: [docs/mcp/overview, docs/mcp/reference, docs/mcp/cursor]
---

Run `claude mcp add relaticle --transport http {{ fact:mcp.url }}`, then `claude mcp login relaticle` to sign in on Relaticle's consent screen and pick one workspace. To skip the browser, pass a personal access token in an `Authorization` header when you add the server.

## Sign in on the consent screen

::::steps
1. Add the server:

   ```bash
   claude mcp add relaticle --transport http https://mcp.relaticle.com
   ```

   `claude mcp list` now shows `relaticle` with `Needs authentication`.
2. Sign in:

   ```bash
   claude mcp login relaticle
   ```

   Your browser opens Relaticle's consent screen, **Authorize Claude Code (relaticle)**.
3. Pick the workspace and click **Authorize**. The terminal prints `Authenticated with "relaticle".`
::::

You can also sign in from `/mcp` inside a Claude Code session. Claude Code stores the sign-in itself, so its configuration holds only the server URL. On a machine without a browser, such as over SSH, `claude mcp login relaticle` prints the sign-in address instead, and `--no-browser` forces that. Open the address on your local machine, then paste the full redirect URL from your browser's address bar back at the prompt. The paste step needs an interactive terminal, so connect with `ssh -t`.

## Use a personal access token

::::steps
1. Create a token for the workspace, as [Create a personal access token](/developers/mcp#create-a-personal-access-token) describes, with the permissions the agent needs.
2. Put it in an environment variable, for example in your shell profile:

   ```bash
   export RELATICLE_TOKEN=your-token
   ```

3. Add the server with a header that reads the variable. The single quotes keep `${RELATICLE_TOKEN}` as written, so Claude Code reads the token each time it connects:

   ```bash
   claude mcp add relaticle --transport http https://mcp.relaticle.com \
     --header 'Authorization: Bearer ${RELATICLE_TOKEN}'
   ```

4. Run `claude mcp list`. It shows `relaticle: {{ fact:mcp.url }} (HTTP) - ✔ Connected`.
::::

When the variable is unset, `claude mcp list` warns `Missing environment variables: RELATICLE_TOKEN`. When the token is wrong or expired, it shows `Server rejected the configured Authorization header (HTTP 401)`. With a header set, Claude Code doesn't fall back to the consent screen.

## Choose where the server is saved

| Scope | Flag | Loads in | Stored in |
|---|---|---|---|
| Local | none, the default | This project, for you only | `~/.claude.json` |
| Project | `--scope project` | This project, for everyone who clones it | `.mcp.json` at the repository root |
| User | `--scope user` | All your projects | `~/.claude.json` |

A server in `.mcp.json` waits as `Pending approval` until each person approves it in a Claude Code session. Keep the token in the environment variable, never in the file: a token typed into the header is saved in plain text.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Workspaces | One per sign-in or token. To reach a second workspace, add the server again under another name with a token for that workspace |
| Review before writing | None in Relaticle. Changes apply as soon as Claude Code calls a tool |
| Token permissions | A tool the token lacks the permission for returns `Invalid ability provided.` |
| Requests | {{ fact:mcp.limits }} MCP tool requests per minute for each user |
| Self-hosted installs | Use your install's URL, such as `https://crm.example.com/mcp` |
