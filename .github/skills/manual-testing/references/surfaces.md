# Surface Playbooks

Concrete how-to for exercising each front door. All UI work goes through `agent-browser` per the global CLAUDE.md. API and MCP go through native tooling.

---

## React app

**Login:** the local login page has one button per seeded account. Load the `agent-browser-relaticle` skill for the accounts, the URL derivation and the form recipes.

**Per matrix cell, capture:**

- Annotated screenshot to `.context/testing/reports/<run-slug>/cell-<N>.png`
- Console output (`agent-browser console`) and page errors (`agent-browser errors`)
- Network 4xx / 5xx (via `agent-browser eval` reading performance entries)

**Specific watches:**
- Loading spinners must clear within 5s.
- A toast appears after every successful action.
- Validation errors render at their field, not only as a banner.
- Bulk-action confirmations show the affected record count.
- After an action that changes the address, `agent-browser get url` matches the expected one, and Back returns to the page before.

---

## Sysadmin panel

Filament and Livewire, at `/sysadmin`. The same capture list holds. `window.Livewire` reads a component's state, as the `agent-browser-relaticle` skill shows.

---

## REST API

**Setup:** Mint a Sanctum token for the test user.

```bash
php artisan tinker --execute "
  \$user = App\Models\User::factory()->create();
  \$token = \$user->createToken('manual-testing')->plainTextToken;
  echo \$token;
"
```

**Drive an endpoint:**

```bash
curl -sS -H "Authorization: Bearer $TOKEN" \
     -H "Accept: application/json" \
     -H "Content-Type: application/json" \
     -X GET https://calm-lemur.test/api/v1/companies | jq .
```

**Per cell, capture:**

- Full HTTP response (status, headers, body)
- Response time (`-w '%{time_total}\n'`)
- Diff against the API resource shape in `app/Http/Resources/`

**Specific watches:**
- Error envelope is consistent: 422 for validation, 401 unauth, 403 forbidden, 404 not found, 500 server error.
- Pagination metadata present on list endpoints (`data`, `links`, `meta`).
- Encrypted custom attributes are returned only to the owner. See `references/multi-tenant-checklist.md`.

---

## MCP server

**Drive a tool via the MCP test harness:**

For the manual testing skill's purposes, exercise the changed MCP tool by calling `mcp__laravel-boost__database-query` first to capture the DB state, then invoking the tool, then re-querying to compare.

Tools to exercise per entity (each entity has all 5):

- `List<Resource>Tool`
- `Show<Resource>Tool`
- `Create<Resource>Tool`
- `Update<Resource>Tool`
- `Delete<Resource>Tool`

If the diff touched a `Base*Tool` (e.g., `BaseUpdateTool`), all 29 entity tools must be smoke-tested.

**Per cell, capture:**

- Tool input/output JSON
- DB state before/after
- Whether the tool's `description` field reflects the change (run a list-tools probe)

**Specific watches:**
- Tool descriptions match the changed schema/validation.
- Error responses match the MCP spec (have a clear, machine-readable error code).
- No encrypted-field plaintext leaks in tool responses.
- Tools refuse cross-tenant operations (see `references/multi-tenant-checklist.md`).
