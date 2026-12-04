---
title: Stay within the REST API rate limits
description: The REST API caps the requests a workspace and each token can make in a minute. Over a limit it answers 429 with a Retry-After header.
order: 3
updated: "2026-12-04"
related: [docs/rest-api/errors, docs/rest-api/pagination, docs/rest-api/authentication]
---

Each workspace can make {{ fact:api.workspace_limit }} REST API requests a minute, and each token {{ fact:api.read_limit }} reads and {{ fact:api.write_limit }} writes, with higher limits on larger Relaticle Cloud plans. Over a limit the API answers `429` with a `Retry-After` header that gives the seconds to wait.

## Limits per minute

{{ fact:api.limits }}

Each request counts against two of three counters: the workspace counter and one of its token's counters. The workspace counter adds up every token in the workspace. Each token has a read counter for `GET` requests and the `POST /v1/{resource}/query` filter endpoints, and a write counter for every other `POST`, and every `PUT`, `PATCH` and `DELETE`. Every request that passes the token and workspace checks counts, including one that fails validation. A token that has used up its writes can still read while the workspace has requests left.

## Read the headers

Every response to a request that passes those checks carries a counter:

```
x-ratelimit-limit: 300
x-ratelimit-remaining: 299
```

The headers show whichever counter has fewer requests left. That is usually the token's read or write counter, and the workspace counter once other tokens have used most of it.

## Handle a 429

A request over a limit returns:

```
HTTP/2 429
retry-after: 23
x-ratelimit-limit: 60
x-ratelimit-remaining: 0
x-ratelimit-reset: 1796382857

{"message": "Too Many Attempts."}
```

::::steps
1. Read `Retry-After`, the seconds until the counter resets. `X-RateLimit-Reset` gives the same moment as a Unix timestamp.
2. Wait that long, then send the request again. Nothing was written, so a retried write never runs twice.
3. Spread a bulk job over time instead of retrying at once. When `X-RateLimit-Remaining` nears `0`, slow down.
::::

A filter query counts as a read. To fetch many records in fewer requests, ask for up to {{ fact:api.max_page_size }} a page, as [Page through a list](/developers/rest-api/pagination) explains.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Window | One minute, counted per workspace and per token |
| Raising a limit | On Relaticle Cloud, a plan with a higher throughput raises all three counters by the same factor |
| Self-hosted installs | The table shows the install's limits, the same for every workspace |
| Failed checks | A request without a valid token (`401`) or outside the token's workspace (`403`) is not counted |
| MCP server | Has its own limit of {{ fact:mcp.limits }} tool requests a minute for each user, higher on larger plans and separate from these |
| AI credits | Never spent by the REST API |
