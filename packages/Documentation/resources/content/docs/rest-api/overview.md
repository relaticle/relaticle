---
title: Read and write CRM records with the REST API
description: The Relaticle REST API reads and writes the companies, people, opportunities, tasks and notes of one workspace. Each request sends a personal access token.
order: 1
updated: "2026-12-25"
related: [docs/rest-api/authentication, docs/rest-api/pagination, docs/mcp/overview]
---

The Relaticle REST API at `https://api.relaticle.com/v1` reads, creates, updates and deletes the companies, people, opportunities, tasks and notes of one workspace. Authenticate your requests with a personal access token.

The [API reference](/developers/api) lists every endpoint, parameter and response, and the OpenAPI spec is at [/openapi.json](/openapi.json). Use the API to sync records with another system or to build your own integration. An AI agent connects through the [MCP server](/developers/mcp) instead.

## Make your first request

::::steps
1. Create a personal access token with the **Read** permission, as [Authenticate REST API requests](/developers/rest-api/authentication) describes.
2. List the companies in the token's workspace:

   ```bash
   curl https://api.relaticle.com/v1/companies \
     -H "Authorization: Bearer YOUR_TOKEN" \
     -H "Accept: application/json"
   ```

3. Read the reply. It is JSON in the [JSON:API](https://jsonapi.org/) shape. `data` holds the first {{ fact:api.page_size }} companies, newest first, each with its custom attribute values under `custom_attributes`. `meta` and `links` lead to the next page, as [Page through a list](/developers/rest-api/pagination) explains.
::::

## Base URL

Relaticle Cloud serves the API at `https://api.relaticle.com/v1`. A self-hosted install serves it at `{APP_URL}/api/v1`, or on its own domain when `API_DOMAIN` is set.

## Resources

| Resource | Path |
|---|---|
| Companies | `/v1/companies` |
| People | `/v1/people` |
| Opportunities | `/v1/opportunities` |
| Tasks | `/v1/tasks` |
| Notes | `/v1/notes` |
| Custom attributes | `/v1/custom-attributes` (read only) |
| Sequences | `/v1/sequences` to read, save, publish, copy and archive follow-up sequences, `/v1/sequences/runs` for the records enrolled in them, and `/v1/sequences/{id}/report` for the totals and rates of one sequence. On Relaticle Cloud they need a paid plan. See the [API reference](/developers/api) |
| Authentication | `/v1/user`, the member a token acts as. See [Authenticate REST API requests](/developers/rest-api/authentication) |

Each record resource supports list (`GET /v1/companies`), create (`POST`), read (`GET /v1/companies/{id}`), update (`PUT` or `PATCH`) and delete (`DELETE`). A create returns `201` with the new record, and a delete returns `204` with no body. Write a custom attribute by its code inside `custom_attributes`, as `GET /v1/custom-attributes` lists them:

```bash
curl https://api.relaticle.com/v1/companies \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"name": "Northwind Logistics", "custom_attributes": {"domains": ["northwind.io"], "icp": true}}'
```

A record link attribute takes a list of record IDs, and the list replaces every link the attribute holds. Send the whole list. `[]` or `null` removes every link. Some links let a record belong to only one other record. Naming a record that another record already holds returns `422` with the holder's name. To move the record, send `{"ids": ["01JZ8K3M5N7P9Q2R4S6T8V0W1X"], "replace": true}`.

## Filter a list

The list endpoints for companies, people, opportunities, tasks and notes take a `filter` object. It can combine native fields, custom attributes and linked records with `$and`, `$or` and `$not`. The [MCP reference](/developers/mcp/reference#filter-records) describes the full grammar, and the MCP server and Rela, the built-in AI assistant, read the same filter.

`GET /v1/companies?filter[name][$contains]=North` sends a filter in the query string, as nested brackets. The query string carries every value as text, and Relaticle converts it to the type of the field.

A long filter can outgrow the URL length limit, so send it in a request body instead. Each of the five record resources has a `query` endpoint:

```
POST /v1/companies/query
POST /v1/people/query
POST /v1/opportunities/query
POST /v1/tasks/query
POST /v1/notes/query
```

The body is a JSON object. It takes `filter`, `sort`, `include`, `fields`, `per_page`, `page` and `cursor`. Every key is optional, and an empty object returns the first page of records. `include` is a comma-separated string or a list of names. A query is a read: it needs only the **Read** permission and counts against the read limit.

```bash
curl https://api.relaticle.com/v1/opportunities/query \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "filter": {
      "custom_attributes": {"amount": {"$gte": 10000}},
      "company": {"custom_attributes": {"icp": {"$eq": true}}}
    },
    "sort": "-created_at",
    "include": "company",
    "per_page": 25,
    "page": 1
  }'
```

The response has the same shape as the matching `GET` list, and `include` adds the linked records under `included`. [Page through a list](/developers/rest-api/pagination) explains how to fetch the next page of a query.

A date operand is `YYYY-MM-DD` or an ISO 8601 date-time such as `2026-10-01T09:30:00Z`. A date-time with an offset, such as `2026-10-01T13:00:00+05:00`, is read as the same instant in UTC. A date without a time covers that whole UTC day.

An empty body counts as no filter. So do `{}` and an empty list `[]`, which is what PHP sends for an empty array. Spaces around an operand are ignored. Use `$is_empty` to find records without a value.

`sort` takes a native field or a custom attribute that holds one value. Prefix it with `-` for descending order. Records without a value for a custom attribute sort last in both directions. [Handle REST API errors](/developers/rest-api/errors) lists what a malformed filter, sort or body returns.

## Value formats

Relaticle stores some custom attribute values in one form, whatever spelling a request sends. A read returns the stored form.

| Field | Stored as |
|---|---|
| Phone | E.164, such as `+14155550100`. An extension is kept as `;ext=12` |
| A domain field, such as a company's `domains` | The bare host in lower case, with no scheme, `www.` or path |
| Other links | The URL, with its host in lower case |
| Date and time | The UTC instant. `2026-10-01T13:00:00+05:00` is stored as 08:00 UTC |

A phone needs a country code. A phone without one returns `422`.

## Upsert a person or company

`POST /v1/people/upsert` and `POST /v1/companies/upsert` update the record that already holds a value, or create one when none does. Name a custom attribute marked unique and the value to look for:

```json
{
  "match": {"field": "emails", "value": "grace.okafor@northwind.io"},
  "name": "Grace Okafor"
}
```

The value matches case-insensitively, including inside multi-value fields. A domain matches with or without a scheme or `www.`. The API returns `201` when it creates a record and `200` when it updates one. When more than one record holds the value, it writes nothing and returns `409` with up to {{ fact:api.upsert_match_limit }} of the matching IDs. An upsert needs both the **Create** and **Update** permissions.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Workspaces | One per token |
| Requests | {{ fact:api.workspace_limit }} a minute per workspace, and {{ fact:api.read_limit }} reads and {{ fact:api.write_limit }} writes per token, higher on larger plans. See [Stay within the REST API rate limits](/developers/rest-api/rate-limits) |
| Page size | 1 to {{ fact:api.max_page_size }} records, {{ fact:api.page_size }} by default |
| Query body | {{ fact:api.query_body_limit }} |
| Record link attribute | {{ fact:links.max_ids }} record IDs in one value |
| Custom attributes | Read only. Create and change them in the app |
| Email and meetings | No endpoints. Email reaches agents through the [MCP server](/developers/mcp) |
| Relaticle Cloud | Works for a workspace with a subscription or a running trial. A paused workspace answers `402` |
| AI credits | Requests spend none. An [AI text in a sequence](/help/sequences/create-a-sequence#let-ai-write-a-part-of-the-email) uses 1 credit when its step is due, even when a request enrolled the person |
| Self-hosted installs | The API is included at no cost |
