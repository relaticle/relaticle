---
paths:
  - 'app/Domain/**'
  - 'app/Web/**'
  - 'packages/Chat/src/Http/**'
  - 'packages/EmailIntegration/src/Http/**'
  - 'packages/ImportWizard/src/Http/**'
  - 'packages/Cloud/src/Billing/Http/**'
  - 'resources/js/pages/**'
  - 'resources/js/components/**'
  - 'resources/js/lib/**'
---

# Domain and web code: Laravel Beyond CRUD

The app splits code the way Brent Roose's Laravel Beyond CRUD does. `app/Domain` says what the
business does. `app/Web` says what a React page asks for and shows. `tests/Arch/BeyondCrudTest.php`
holds every rule below, unless the rule says that a reviewer reads for it.

## Where a class goes

| Layer | Path | Folders |
|---|---|---|
| Domain | `app/Domain/<Area>/<Folder>/` | `Actions`, `Data`, `Enums`, `Events`, `Exceptions`, `Queries`, `Rules`, `Support` |
| Web | `app/Web/<Area>/<Folder>/` | `Controllers`, `Enums`, `Middleware`, `Presenters`, `Requests`, `Support`, `ViewModels` |

An area is a business word (`Records`, `Inbox`, `Workspaces`), never a technical one. A new class for a
React screen goes here, and so does a class of the old layout that a React change rewrites.

`app/Models`, `app/Enums`, `app/Actions` and `app/Queries` keep the code that the app, the REST API,
MCP and chat share today. Do not move a class only to change its folder: `App\Models` is imported in
about 1,900 files. A package is a domain of its own, so its `Actions`, `Data` and `Queries` stay in the
package, and its `Http` folder is its web layer.

## The domain knows no page

- It takes the acting user, the workspace and a data object as arguments. It never reads a request, a
  session, `auth()` or `CurrentWorkspace`, and never returns a response.
- It never uses Filament. `ExportRecords` is the one listed exception, because the CSV exporters are
  Filament's.
- An action has one public method, `execute()`, and checks the permission itself. Only
  `app/Domain/<Area>/Actions` may write to the database: `EloquentWriteOutsideActionRule` (PHPStan) fails
  a write anywhere else in the two layers.
- It takes a `CrmEntity`, never a `RecordPage`, because a page is a web word.

## A web controller stays thin

- It has only the resource methods or `__invoke`. A button that changes state is a controller of its own
  (`RecordFavoriteController`), never an extra method.
- `#[ActiveWorkspace] Workspace $workspace` gives it the workspace, or answers 404. It never asks
  `CurrentWorkspace`.
- A form request turns input into a data object: `RecordFormRequest::toInput()` returns `RecordInput`.
- An Inertia page gets a view model that implements `ProvidesInertiaProperties`, never an array. A JSON
  answer with more than one plain value gets a view model that implements `Arrayable`. A reviewer reads
  for the JSON half.
- A presenter shapes one part that several pages share (`RecordCells`). A view model shapes one whole
  answer and composes presenters.

## Who uses the web layer

`App\Web` is used by itself, by the `Http` folders of the packages and by the providers. A service, an
action or a query that needs it is in the wrong layer.

## A route of the app

- A page is a `GET` in `routes/app.php` inside `AppRoutes::inWorkspace()`. `AppRoutes` puts it on the app's
  domain or path, names it `app.*`, and `OpenWorkspace` binds the workspace the address names. Cloud adds its
  own in `packages/Cloud/routes/app.php`
- `route('app.companies.index')` needs no workspace inside a request that opened one. A mail, a job or a
  command passes it: `route('app.companies.index', $workspace)`
- A read or a change behind a page is a route in `routes/frame.php` or `routes/records.php`
- A page or address of a switched-off feature answers 404

## Adding an entity to the shared record pages

Add a case to `App\Web\Records\Enums\RecordPage`. It owns the shape, tabs, highlights and exporter. A difference between two entities is a method on that enum or on `CrmEntity`, never an
`if` on the model class inside a presenter. No test reads for this, so a reviewer does.

## A page opens at once

- A plain `<a>` to a React page is enough. `useVisits()` on the frame opens it inside the open document and reads
  it ahead while the mouse rests on it. `tests/Browser/CRM/ReactVisitsTest.php` fails when such a link loads a new
  document.
- What a page is about comes with the page: the rows of a list, the cards of a board. A second read costs another
  round trip and starts the application again, about 200 ms, where the rows themselves cost 75 ms. The `Records/Index`,
  `Boards/Index` and `Notes/Index` tests fail when they no longer come along.
- A slow part beside that, such as the activity of a record, is a `SlowProp`. It follows the page on a click and comes
  along when the page is read ahead, which `Inertia::defer` never does. No test reads for this, so a reviewer does.
- A page that is read ahead changes nothing: check `$request->prefetch()` before a GET keeps a choice or uses
  something up.
- A part with a script of its own is `part(() => import('./RichText'))` from `resources/js/lib/part.tsx`, never
  React's `lazy`. `part` reads the script while the page rests and then draws at once. React holds every fallback for
  300 ms, also when the script is there. `tests/Arch/ConventionsTest.php` fails a `lazy(` anywhere else.

## An effect names what it reacts to

A value an effect reacts to stands in its list. A value it only reads goes through React's `useEffectEvent`, so the effect
does not start again when that value changes. What is made once for the life of a part, such as the extensions of an
editor, is a `useState` initializer. `pnpm exec oxlint` fails an effect that leaves a value out, and CI runs it after the
type check.

## A part that breaks

`Boundary` (`resources/js/components/Boundary.tsx`) keeps an error in the part that made it. The frame has one around
the page and one around each window over the page, so a new window goes inside a `<Boundary isWindow>` of its own. Without
one, React removes the whole page. `ReactVisitsTest` fails when a page that breaks takes the frame along. No test reads
for a new window without one, so a reviewer does.

## An error opens a page of the app

`App\Web\Frame\Support\ErrorPages` draws `Steps/Notice` for a 401, 403, 404, 410, 419 and 429 when a person opens a page of
the app or a link we sent. A form, a poll or a picture that fails leaves the open page where it is. A 500 and a 503 stay
plain, because a page that says the app is broken must not need the app. `tests/Feature/CRM/ReactNoticesTest.php` holds each
of them. A route outside the path or domain of the app counts as the app by its middleware (`auth`, `guest`, `signed`,
`filament.actions`, which the export download carries).

Every page of the app draws React. `tests/Smoke/ReactPagesTest.php` fails one that does not.
