---
name: agent-browser-relaticle
description: "Use whenever driving agent-browser against the local Relaticle app (relaticle.test and its worktrees) for testing, QA, business review, or UI automation. Covers this codebase's two interfaces: the customer app (React and Inertia) and the sysadmin panel (Filament and Livewire). Holds URL derivation, one-click local logins, seeded accounts, form, select and date recipes, reading page props, queue and Reverb hazards, and session isolation. Every hard fact is a DATED CACHED HINT. When one fails, re-derive it from the running app and update this file. Not for other sites or generic browser automation."
---

# agent-browser and Relaticle: a cookbook of dated hints

**Prime rule: the facts below are cached hints.** URLs, routes, selectors and seeders change. When a pattern fails **twice**, stop retrying. Re-derive it from the running app, make it work, then **update this file** with the new pattern and today's `verified:` date.

The customer app under `/app` is React. The `sysadmin` panel is Filament, and only it has Livewire, `$wire` and `.fi-*` classes. A recipe for one never works on the other.

## 1. Derive the URLs

```bash
php artisan tinker --execute 'echo json_encode([
  "base"            => config("app.url"),
  "app_domain"      => config("app.app_panel_domain"),
  "app_path"        => config("app.app_panel_path", "app"),
  "sysadmin_domain" => config("app.sysadmin_domain"),
  "sysadmin_path"   => config("app.sysadmin_path", "sysadmin"),
]);'
```

- Customer app: `https://{app_domain}` when set, else `{base}/{app_path}`.
- Sysadmin: `https://{sysadmin_domain}` when set, else `{base}/{sysadmin_path}`.
- Routing is per checkout, so run the block in every workspace. A worktree is served as `https://<folder>.test`. Empty `APP_PANEL_DOMAIN` and `SYSADMIN_DOMAIN` mean paths: `https://<folder>.test/app` (verified: 2026-12-31). Set values mean hosts: `https://app.relaticle.test` (verified: 2026-06-12).
- The route table is the truth for an entry point. The customer app names its routes `app.*` (`app.login`), and the panel names its own `filament.sysadmin.*`.
- Host unreachable: `herd sites` and `herd links` show what Herd serves. `.env` and `config()` disagree: `php artisan config:clear`.

## 2. Start a session

```bash
export AGENT_BROWSER_SESSION="<purpose>-<run-id>"   # unique per agent, sessions are machine-global
export AGENT_BROWSER_IGNORE_HTTPS_ERRORS=1          # Chromium refuses Herd's certificate
agent-browser set viewport 1920 1080
agent-browser open "$APP_PANEL_URL/login"
```

Keep one session per run and close it at the end. Many stale sessions make the daemon hang: `pkill -9 -f agent-browser; sleep 3`, then open again (verified: 2026-06-12).

## 3. Accounts

`LocalSeeder` seeds the accounts of `database/seeders/Personas/PersonaCatalog.php`, all with the password `password` (verified: 2026-12-31):

- `marcus@getnorthwind.com`: owner of Northwind, the workspace with real-looking data. `sofia@` is its admin and `jonas@` its member.
- `owner@relaticle.test`, with `admin@` and `member@` in the same workspace.
- `empty@`, `fresh@`, `trial@`, `paused@`, `past-due@`, `pro@`, `enterprise@relaticle.test`: one billing or data state each.
- `sysadmin@relaticle.com`: the sysadmin panel, from `SystemAdministratorSeeder`.

A login fails: run `php artisan db:seed --class=LocalSeeder`, then `--class=SystemAdministratorSeeder`, then make a namespaced user with a factory. `LocalSeeder` also tops up AI credits.

## 4. Log in

**Customer app** (verified: 2026-12-31). The local login page has one button per account, and it needs no password:

```bash
agent-browser eval '(()=>{[...document.querySelectorAll("button")].find(b=>b.innerText.trim()==="marcus@getnorthwind.com").click();return 1})()'
sleep 4
agent-browser eval 'location.pathname'   # /app/northwind
```

Typing works too, one step at a time: the email and "Continue", then the password.

**Sysadmin** (verified: 2026-12-31): "Developer Login" signs in with one click. A fresh administrator then lands on `/sysadmin/multi-factor-authentication/set-up`. The form has "Email address", "Password" and "Sign in". Its Filament inputs carry no `name`, so target them by label. `input[name="email"]` matches a hidden field of the login-link form, and filling that one hung the daemon.

## 5. Drive the customer app (React)

Find controls by role and name. Every recipe here is verified on 2026-12-31 with agent-browser 0.45.0.

```bash
agent-browser find role button click --name "New task"
agent-browser find label "Title" fill "Call Acme"
agent-browser find role combobox click --name "Customer Tier"
agent-browser find role option click --name "Enterprise"
agent-browser click '[id="field-custom_attributes-due_date"]'
agent-browser find role button click --name "Friday, January 15th, 2027"
agent-browser find role button click --name "Create" --exact
```

- `--name` matches a part of the name and takes the first hit. Without `--exact`, "Create" presses "Create & create another", and the form stays open.
- Every field has the id `field-<key>`, or `field-custom_attributes-<code>` for a custom attribute.
- A toast sits in `[role=region][aria-live=polite]`, and the toast itself has `role="dialog"`. Leave it out when you check that a form closed.
- The closed "Chat side panel" is always in the DOM as a hidden `[role=dialog]`. Count only elements with `getClientRects().length > 0`.
- The first page's props are JSON in the document: `JSON.parse(document.querySelector("script[data-page]").textContent)` holds `component`, `props` and `url`. After a click inside the app it still shows the first page, so open the address again before you read it.
- Links inside the app are Inertia visits, so the document does not reload. Wait for the new content or read `location.pathname`.
- Switch workspace with the button that carries the workspace's name. Tinker cannot switch it for a running session.

## 6. Drive the sysadmin panel (Filament and Livewire)

`$wire` does not exist inside `agent-browser eval`. Find the component first (verified: 2026-06-12):

```js
const meta = window.Livewire.all().find(c => /ListWorkspaces/.test(c.name)); // {id, name} only
const comp = window.Livewire.find(meta.id);
await comp.call("mountAction", "delete", { recordKey: "<id>" });
await comp.set("mountedActions.0.data.reason", "why", true);
await comp.call("callMountedAction");
```

- Await every call. `comp.get("data")` reads a form's state.
- Modals fade for about 300ms: `agent-browser wait '.fi-modal-window:not([data-state="open"])' 2000`.
- A failed Livewire request leaves a full-screen error over the page, and every later screenshot shows it. Open the page again after an error.

## 7. Snapshots, evals and screenshots

- Use `agent-browser snapshot -i -c -d 8`. Refs (`@e12`) change between snapshots, so act right after you take one.
- Evals share one scope, so a second top-level `const x` throws. Wrap each eval in `(()=>{ ... })()`.
- Give `screenshot` an absolute path. It reads a relative path that holds `/` as a CSS selector (verified: 2026-06-12).
- For a picture in a deliverable, invoke `Skill('screenshot-with-callout')` before each shot.
- A long session can return stale frames. Test it with `eval 'document.body.style.outline="40px solid red"'`: no red border in the next picture means the frame is stale. Start a new session, and when that fails too, read computed styles and rects instead (verified: 2026-08-23).
- `agent-browser set media dark` switches the theme for a member whose appearance follows the system.
- `agent-browser find --help` prints the exact syntax of the installed version.

## 8. Environment hazards

- **A workspace without a plan or trial opens only billing** (verified: 2026-08-25). `EnsureHostedWorkspaceAccess` redirects every page. Fix a factory workspace first: `$workspace->forceFill(['trial_ends_at' => now()->addDays(14)])->save();`
- **Herd apps share Redis.** Another app's Horizon can take this app's jobs (verified: 2026-06-11). Set an own `REDIS_DB`, then dispatch a sentinel job and see this checkout's worker run it.
- **Reverb**: a stale bundle points at the wrong websocket host, and the chat looks dead. Run `pnpm run build` and read `agent-browser console` (verified: 2026-06-10).
- **After a branch switch** log in again.
- **Chat runs use up AI credits.** Seed `LocalSeeder` again before a long one.

## 9. Check a write in the database

The screen is the proof, and the database only confirms it:

```bash
php artisan tinker --execute '$c = \App\Models\Company::withoutGlobalScopes()->where("name", "br-rel-test")->first(); echo $c ? "found:".$c->id : "missing";'
```

Without a bound workspace a scoped query returns no rows. `resolve(\App\Support\CurrentWorkspace::class)->within($workspace, fn () => ...)` binds it, and the custom attributes with it. Never use tinker to fix or fake a result. An error on the screen is a finding.

## 10. Turnstile on the signup step (verified: 2026-09-10)

- The widget lives in a closed shadow root, so `document.querySelector("iframe[src*=challenges]")` is always null.
- Cloudflare's dummy site keys drive each state: `1x…AA` passes silently, `3x…FF` shows the checkbox, `2x…AB` always fails. The secret `1x…AA` accepts the dummy token.
- Click the checkbox by coordinates: `agent-browser mouse move X Y && agent-browser mouse down && agent-browser mouse up`.

## 11. WebKit pass

agent-browser drives Chromium only. A page can pass here and break in Safari, so run WebKit after any change to a component, a stylesheet or an icon.

- A surface with a browser test: `php artisan test --compact <files> --browser safari`. The value is `safari`, not `webkit`. Install the engine once: `pnpm exec playwright install webkit`.
- Anything else: a short Playwright script from the repo root with `const { webkit } = require("playwright")`, `ignoreHTTPSErrors: true`, and the login button of section 4. Take a screenshot and look at it.
- A bug the user sees and Chromium does not show: reproduce it here first. `getBoundingClientRect()` in both engines tells whether the engines differ.
