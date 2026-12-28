# Relaticle Code Review Guidelines

## Repository Context

Multi-tenant SaaS CRM with paying customers. Tenant isolation is the highest-priority concern. A single cross-tenant data leak is a critical security incident. The tenant is a workspace (`App\Models\Workspace`). CRM models carry a `WorkspaceScope` global scope that fails closed: with no workspace bound it returns no rows. `Model::unguard()` is enabled globally.

Stack: PHP 8.5, Laravel 13, Filament 5, Livewire 4, Pest 5, Tailwind CSS 4.

CI enforces: PHPStan level 7, Pint formatting, Rector, 100% type coverage, full test suite. CI does **not** enforce: code coverage percentage, mutation testing, or required reviewer count.

## Tenant Isolation: Flag These

`App\Models\Scopes\WorkspaceScope` is declared on the model itself (Company, People, Opportunity, Task, Note and others), so it applies in panels, API routes, jobs and commands alike. It reads the workspace bound in `App\Support\CurrentWorkspace`. A job, command or webhook that starts with none bound must run inside `CurrentWorkspace::within($workspace, fn () => ...)`, or it reads nothing.

Flag any of these patterns:

- `DB::table()` or `DB::select()` on a workspace-scoped table without a `WHERE workspace_id` clause
- `withoutGlobalScopes()` that removes all scopes instead of only `SoftDeletingScope`
- `withoutGlobalScope(WorkspaceScope::class)` with no explicit `where('workspace_id', ...)` beside it
- New Eloquent model on a table with a `workspace_id` column missing the `HasWorkspace` trait or the `WorkspaceScope`
- New jobs, commands or webhooks that query workspace-scoped models without binding a workspace
- Queries using `->getQuery()`, which returns the base query without applying global scopes. `->toBase()` applies them and is safe

```php
// Correct: only strips soft delete scope, WorkspaceScope remains active
return parent::getEloquentQuery()
    ->withoutGlobalScopes([SoftDeletingScope::class]);

// Dangerous: strips ALL scopes including WorkspaceScope
return parent::getEloquentQuery()
    ->withoutGlobalScopes();
```

## Authorization: Flag These

Policies exist for Company, People, Opportunity, Task, Note. They check `$user->hasWorkspaceCapability($record->workspace_id, ...)`.

- New controller action or Livewire method without `$this->authorize()` or policy check
- New Filament resource without a corresponding policy
- Livewire actions that modify records without verifying the record belongs to the current workspace
- Mass assignment from user-supplied request data. `Model::unguard()` is global, so `$fillable` filters nothing. Only validated, explicitly listed keys may reach `create()` or `update()`

```php
// Correct: authorize before acting
public function delete(string $id): void
{
    $record = Company::findOrFail($id);
    $this->authorize('delete', $record);
    $record->delete();
}

// Dangerous: no authorization, any authenticated user can delete any record
public function delete(string $id): void
{
    Company::findOrFail($id)->delete();
}
```

## Data Safety: Flag These

- Raw SQL with interpolated variables instead of parameter bindings (`?`)
- `DB::table()->upsert()` or `DB::table()->insert()` on workspace-scoped tables without a `workspace_id` in the data payload
- Export logic that doesn't filter data rows by `workspace_id`
- New public routes without auth middleware
- File uploads without MIME type and size validation
- `env()` calls outside of `config/` files

```php
// Correct: parameterized binding
DB::select('SELECT * FROM companies WHERE workspace_id = ?', [$workspaceId]);

// Dangerous: interpolated variable in SQL
DB::select("SELECT * FROM companies WHERE workspace_id = {$workspaceId}");
```

## Test Coverage: Flag These

New features or modified behavior should include corresponding Pest tests. There is no coverage gate in CI, so this must be caught in review.

- New Filament resource, Livewire component, or controller action without tests
- Modified business logic without updated tests
- Tests that only check the happy path. Cover validation failures and authorization denials too
- Tests that create records without scoping to a specific workspace (relying on implicit scope rather than explicit `->for($workspace)`)

## PHP Standards

- Every file: `declare(strict_types=1);`
- Typed properties, explicit return types (including `void`), parameter type hints
- Constructor property promotion: `public function __construct(private UserService $service) {}`
- No empty zero-parameter constructors
- Short nullable: `?string` not `string|null`
- Always use curly braces, even single-line bodies
- Write code that needs no comment. A 2-line *why* only where the code cannot say it, never what it does; docblocks carry types only
- Enum keys: TitleCase (`FavoritePerson`, `Monthly`)

## Code Style

- Happy path last. Handle errors first and return early
- Avoid `else`; use early returns
- String interpolation over concatenation
- Descriptive names: `$failedChecks` not `$checks` with a comment

## Laravel Conventions

- `Model::query()` not `DB::` for workspace-scoped data
- Eager load relationships to prevent N+1
- Form Request classes for validation, not inline
- `config()` not `env()` outside config files
- Named routes with `route()`
- Policies and gates for authorization
- Queued jobs with `ShouldQueue` for expensive operations
- `casts()` method, not `$casts` property
- Middleware in `bootstrap/app.php`, not a Kernel class
- **PostgreSQL exclusively**. No SQLite/MySQL compatibility layers, driver checks, or conditional SQL
- Migrations carry only `up()` methods, never `down()`

## Filament 5

- Form fields: `Filament\Forms\Components\`
- Layout (Grid, Section, Tabs): `Filament\Schemas\Components\`
- Infolist entries: `Filament\Infolists\Components\`
- Utilities (Get, Set): `Filament\Schemas\Components\Utilities\`
- All actions live in `Filament\Actions\`, never `Filament\Tables\Actions\`
- Icons: Lucide names (`lucide-<name>`), outline only. Brand logos stay Remix Icon `fill`. Never `Heroicon`
- File visibility: `private` by default
- `Grid`, `Section`, `Fieldset` no longer span all columns by default
- `deferFilters()` is now the default table behavior

## Livewire 4

- `wire:model` is deferred by default; `wire:model.live` for real-time
- Namespace: `App\Livewire`
- Events: `$this->dispatch()`
- Validate and authorize in actions
- `wire:key` in loops

## Testing

- All tests use Pest with factories and factory states
- `mutates(ClassName::class)` to declare coverage intent
- Named assertions: `assertForbidden()` not `assertStatus(403)`
- Datasets for repetitive validation tests

## Tailwind CSS 4

- No deprecated utilities: `bg-opacity-*` is `bg-black/*`, `flex-shrink-*` is `shrink-*`
- Gap utilities for spacing, not margins between siblings
- `dark:` variants when existing components support dark mode
- CSS-first config with `@theme`, not `tailwind.config.js`
