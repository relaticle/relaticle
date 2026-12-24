---
title: Handle REST API errors
description: Every REST API error returns JSON with a message, and a 422 adds an errors object keyed by field. See what each status code means and how to fix it.
order: 4
updated: "2026-12-24"
related: [docs/rest-api/rate-limits, docs/rest-api/authentication, docs/rest-api/overview]
---

Every REST API error returns a JSON body with a `message` that says what went wrong. A validation failure returns `422` and adds an `errors` object keyed by the field or filter path to fix.

## Handle an error

::::steps
1. Branch on the HTTP status. The [status codes](#status-codes) table says what each one means and what to do.
2. On a `422`, read each key under `errors` and fix the field or filter path it names, then send the request again.
3. On a `429`, wait the number of seconds in the `Retry-After` header, then send the same request again.
::::

## The error body

Most errors carry only a message, like this `403` for a token without the permission:

```json
{"message": "Invalid ability provided."}
```

A `422` adds `errors`. Each key names a field, or the path inside a filter, and lists its messages:

```json
{
  "message": "The per page field must not be greater than 100.",
  "errors": {
    "per_page": ["The per page field must not be greater than 100."]
  }
}
```

Read `errors` to fix a request, and show `message` to a person. The [API reference](/developers/api) lists the errors each endpoint can return.

## Status codes

| Status | Meaning | What to do |
|---|---|---|
| `400` | A `sort`, `include` or `fields` name the endpoint doesn't accept. The message lists the allowed names | Use a name from the message |
| `401` | No token, or a wrong, expired or deleted one: `Unauthenticated.` | Send a valid token. See [Authenticate REST API requests](/developers/rest-api/authentication) |
| `402` | Relaticle Cloud only: the workspace is paused, or a sequence endpoint was called without a paid plan. The body adds an `error` code and an `upgrade_url` | Subscribe the workspace, then retry |
| `403` | The token lacks the permission for the method, its member has left the workspace, or the role may not make this change | Create a token with the permission, or ask an admin about your role |
| `404` | No record with that ID in the token's workspace, or no such endpoint | Check the ID and the path |
| `409` | An upsert matched more than one record. The body lists up to {{ fact:api.upsert_match_limit }} IDs under `matches`, and nothing was written | Merge the duplicates, then retry |
| `413` | A query body over {{ fact:api.query_body_limit }} | Split the filter into several requests |
| `422` | The request failed validation. `errors` names each field to fix | Fix the named fields |
| `429` | A rate limit was reached | Wait the seconds in `Retry-After`. See [Stay within the REST API rate limits](/developers/rest-api/rate-limits) |

## Filter errors

A filter error is a `422` keyed by the path of the part to fix. An unknown filter name is one of them. This example comes from a company list, and the message lists the names you can use:

```json
{
  "message": "Unknown filter stage. Use one of: name, created_at, updated_at, creation_source, creator, accountOwner, people, opportunities, custom_attributes, $and, $or, $not.",
  "errors": {
    "filter.stage": ["Unknown filter stage. Use one of: name, created_at, updated_at, creation_source, creator, accountOwner, people, opportunities, custom_attributes, $and, $or, $not."]
  }
}
```

These requests also return `422`:

- A date operand that is neither `YYYY-MM-DD` nor an ISO 8601 date-time.
- A blank operand, such as `{"$contains": "   "}`. Use `$is_empty` to find records without a value.
- A query body that is not a JSON object. That includes truncated JSON, a bare string or number, and a body sent without the `application/json` content type. An empty body and an empty list `[]` count as no filter.
- A query body key the endpoint does not take. The message lists the accepted keys.
- A flat filter of the earlier API, such as `filter[company_id]` or `filter[assignee_ids]`. The message names the replacement, such as `company_id was replaced. Use company (or companies) with $in.`

A `sort` on a custom attribute that holds a list, such as email, phone, link or tags, is a `400`, like any other sort the endpoint doesn't accept.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Language | Translated messages use the install's default language, not the member's. Some messages are always in English. Relaticle Cloud answers in English |
| Error codes | No machine-readable code per error, except `workspace_subscription_required` on a `402`. Branch on the status and the `errors` keys |
