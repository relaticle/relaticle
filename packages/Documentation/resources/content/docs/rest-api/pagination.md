---
title: Page through a REST API list
description: REST API lists return 15 records a page by default and up to 100 with per_page. Page by number with page, or with a cursor for a long result.
order: 5
updated: "2026-12-04"
related: [docs/rest-api/overview, docs/rest-api/rate-limits, docs/rest-api/errors]
---

A REST API list of companies, people, opportunities, tasks or notes returns {{ fact:api.page_size }} records a page unless `per_page` sets 1 to {{ fact:api.max_page_size }}. Ask for the next page by number with `page`, or send `cursor=true` and follow `meta.next_cursor` through a long result.

## Page by number

```bash
curl "https://api.relaticle.com/v1/companies?per_page=50&page=2" \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Accept: application/json"
```

The response carries the position under `meta` and ready-made URLs under `links`:

| Key | Holds |
|---|---|
| `meta.current_page`, `meta.last_page` | This page and the last one |
| `meta.total` | The number of records that match |
| `meta.per_page`, `meta.from`, `meta.to` | The page size and the positions of this page's first and last record |
| `links.next`, `links.prev` | The URL of the next or previous page, or `null` |

Stop when `links.next` is `null`. A `page` past the last one returns `200` with an empty `data` list.

## Page with a cursor

A cursor holds your place in the list, so a record added while you page never shifts the next page. Use it to read a whole workspace, such as for a sync.

::::steps
1. Send `cursor=true` for the first page: `GET /v1/companies?per_page=100&cursor=true`.
2. Read `meta.next_cursor` in the response.
3. Send the same request with `cursor` set to that value. `links.next` holds the same URL.
4. Stop when `meta.next_cursor` is `null`.
::::

A cursor response has no `total`, `current_page` or `last_page`. It sorts by `name` (`title` on tasks and notes), `created_at` or `updated_at`, and `created_at` descending by default.

## Page a filter query

A `POST /v1/{resource}/query` body takes `per_page`, `page` and `cursor` like the query string. To fetch the next page, send the same body again with the next `page`, or with `cursor` set to `meta.next_cursor`. The `links` URLs of a query cannot be fetched with `GET`, so page a query by sending the body again.

```json
{"filter": {"name": {"$contains": "North"}}, "per_page": 100, "cursor": true}
```

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Page size | `per_page` from 1 to {{ fact:api.max_page_size }}. A number outside that range returns `422` |
| `page` and `cursor` together | `422`. Send one or the other |
| An unreadable cursor | `422`. Send `true`, or a `next_cursor` from the previous page |
| A cursor with a custom attribute sort | `400`. Sort by a custom attribute with `page` only |
| A cursor from another sort | Can return `422`. Keep the same `sort` for every page |
| Page number | Up to {{ fact:api.max_page }}. A higher `page` returns `422` |
| Custom attributes list | `GET /v1/custom-attributes` takes `page` and `per_page`, but no cursor |
| Requests | Every page counts as one read against the [rate limits](/developers/rest-api/rate-limits) |
