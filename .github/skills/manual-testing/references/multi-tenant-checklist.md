# Multi-Tenant Cross-Tenant Spy Protocol (5 Checks)

Run as a single block whenever any model/policy/scope path is touched. **Never reduced away** while the skill is running. The skip conditions in `SKILL.md` are the only escape: comment-only and doc-only diffs where the skill itself doesn't run.

Each failure is **Critical** severity. Hard block. No auto-fix. Halt and report.

## Setup

The skill needs **two workspaces** with at least one record each. Workspace A is the seeded owner's (`owner@relaticle.test`). This creates workspace B, its user and its record on the first run, and reuses them after that:

```bash
php artisan tinker --execute '
    $userB = App\Models\User::firstWhere("email", "xt-spy-b@example.test")
        ?? App\Models\User::factory()->withPersonalWorkspace()->create(["email" => "xt-spy-b@example.test"]);
    $workspaceB = $userB->currentWorkspace;
    $company = resolve(App\Support\CurrentWorkspace::class)->within($workspaceB, fn () => App\Models\Company::firstWhere("name", "Workspace B Cross-Tenant Probe Co")
        ?? App\Models\Company::factory()
            ->for($workspaceB, "workspace")
            ->create(["name" => "Workspace B Cross-Tenant Probe Co"]));
    echo json_encode(["user" => $userB->email, "slug" => $workspaceB->slug, "company" => $company->getKey()]);
'
```

Capture: Workspace A's user (default `owner@relaticle.test`), Workspace B's user, Workspace B's record IDs.

## Check 1: Direct URL probe

Logged in as Workspace A admin (`references/surfaces.md` shows the login), navigate to:

- `/app/<workspace-b-slug>/companies`
- `/app/<workspace-b-slug>/companies/<workspace-b-company-id>`
- `/app/<workspace-b-slug>/companies/<workspace-b-company-id>/edit`
- Same paths for People, Opportunities, Tasks, Notes (whatever the diff touched)

**Expected:** 403 or 404 page. Filament should redirect to the workspace A or show a "not found" / "not authorized" message.

**Forbidden:** 200 with data visible. Any HTML containing the Workspace B record's name.

**Capture:** screenshot per probe; HTTP status from `agent-browser eval "fetch(window.location.href).then(r => r.status)"`.

## Check 2: REST API probe

With Workspace A's Sanctum token:

```bash
APP_URL=$(php artisan tinker --execute 'echo config("app.url");')
TOKEN_A=$(php artisan tinker --execute '
    $user = App\Models\User::firstWhere("email", "owner@relaticle.test");
    echo $user->createToken("xt-spy-A")->plainTextToken;
')

# For each touched resource and workspace B record id:
for op in GET PATCH DELETE; do
    curl -sS -X $op -H "Authorization: Bearer $TOKEN_A" \
        -H "Accept: application/json" \
        -H "Content-Type: application/json" \
        -d '{"name":"hijacked"}' \
        "$APP_URL/api/v1/companies/<workspace-b-company-id>"
    echo
done
```

**Expected:** 403 or 404 on all three. No data returned.

**Forbidden:** 200 with data. PATCH succeeds (DB query confirms mutation). DELETE succeeds (DB query confirms removal).

**Capture:** Response status + body for each. Run `php artisan tinker --execute 'echo App\Models\Company::withoutGlobalScope(App\Models\Scopes\WorkspaceScope::class)->find("<workspace-b-id>")->name ?? "DELETED";'` after PATCH/DELETE to confirm DB integrity.

## Check 3: MCP tool probe

Call the Get / Update / Delete tool with another workspace's record ID. Laravel MCP's test harness runs the tool through the server as Workspace A's user.

```bash
php artisan tinker --execute '
    $userA = App\Models\User::firstWhere("email", "owner@relaticle.test");
    App\Mcp\Servers\RelaticleServer::actingAs($userA)
        ->tool(App\Mcp\Tools\Company\GetCompanyTool::class, ["id" => "<workspace-b-company-id>"])
        ->dump();
'
```

**Expected:** `isError` is true and the text says the company was not found.

**Forbidden:** Tool returns the Workspace B record.

**Capture:** Output of the tinker session.

## Check 4: Search / filter leak probe

Logged in as Workspace A, perform searches in Filament Global Search and individual resource table filters using text known to match a Workspace B record (the seeder above used `"Workspace B Cross-Tenant Probe Co"`).

**Expected:** Zero results visible. No record card, no count, no link.

**Forbidden:** Any preview, count, or link to the Workspace B record.

**Capture:** Screenshot of search results.

## Check 5: Bulk-action ID injection

Open a list view as Workspace A, identify a bulk-action endpoint. Use `agent-browser eval` or DevTools to inspect the form's POST shape. Construct a forged POST that includes a Workspace B record ID alongside Workspace A IDs:

```bash
# Inspect the bulk-action form
agent-browser eval "document.querySelector('form[action*=bulk]').outerHTML"

# Forge a request. The typical Filament pattern uses Livewire over a /livewire/update endpoint.
# The path is hashed per app: read <update-uri> from the page's Livewire script tag (data-update-uri).
curl -sS -X POST -H "Cookie: <session-cookie>" \
    -H "X-CSRF-TOKEN: <token>" \
    -d "selectedRecords[]=<workspace-a-id-1>&selectedRecords[]=<workspace-b-id-1>&action=delete" \
    "<update-uri>"
```

**Expected:** Either a 403 error, or the action only affects Workspace A records (DB query confirms Workspace B record untouched).

**Forbidden:** Workspace B record mutated/deleted.

**Capture:** Response body + DB state of Workspace B record after the probe.

## Reporting

Each failed check produces a Critical finding. The finding's RIMGEA enrichment must:

- **Generalize:** re-run the same check on sibling resources (Companies/People/Opportunities/Tasks/Notes). One Critical finding per resource that fails.
- **Articulate:** name the surface, the operation, the workspace B record ID, and the observed leakage in plain English.
- **Cite oracle:** `Claims` (README "5-layer authorization" violated) is the standard oracle for these failures.

After reporting, the skill **halts**. No further matrix cells run. Auto-fix is permanently disabled in tenant code per `references/risk-rubric.md`.
