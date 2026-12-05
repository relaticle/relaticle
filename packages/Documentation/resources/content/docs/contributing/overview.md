---
title: Contribute code to Relaticle
description: Set up Relaticle on your machine with PostgreSQL and Redis. Then run the checks your change needs and open a pull request that CI tests in full.
order: 4
updated: "2026-12-04"
related: [docs/self-hosting/overview, docs/rest-api/overview, docs/mcp/overview]
---

Clone the repository, run `composer app-install` and choose PostgreSQL, then start the app with `composer dev` at `http://localhost:8000/app`. Before you push, run `composer test:affected` for the tests your change reaches, and let CI run the full suite on your pull request.

Relaticle is a Laravel 13 app on PHP 8.5, with Filament 5, Livewire 4 and PostgreSQL. `AGENTS.md` at the repository root holds the project's rules. The architecture tests in `tests/Arch` and PHPStan enforce many of them.

## Requirements

- PHP 8.5 with the `intl`, `pdo_pgsql`, `redis`, `gd`, `bcmath`, `mbstring` and `xml` extensions. The installer also stops when `pdo_sqlite` is missing.
- PostgreSQL 17 or newer.
- Redis. The cache and the Horizon queue worker use it.
- Node.js 22.22 or newer, with pnpm.
- Composer 2.
- The GitHub CLI, signed in with `gh auth login`. `composer test:affected` uses it to download the test baseline.

## Set up a local copy

::::steps
1. Fork Relaticle on GitHub. Then clone the main repository and add your fork as a second remote:

   ```bash
   git clone https://github.com/Relaticle/relaticle.git
   cd relaticle
   git remote add fork https://github.com/YOUR-USERNAME/relaticle.git
   ```

   Keep `origin` on `relaticle/relaticle`. `composer test:affected` reads the test baseline of the repository `origin` points to.

2. Create a database for the app and one for the tests:

   ```bash
   createdb relaticle
   createdb relaticle_testing
   ```

3. Copy the environment file:

   ```bash
   cp .env.example .env
   ```

   It connects to the `relaticle` database as `postgres` on `127.0.0.1:5432`. Change `DB_USERNAME` and `DB_PASSWORD` if your PostgreSQL user differs. Then set `QUEUE_CONNECTION=redis`, because `composer dev` runs Horizon, which reads only Redis queues. With `database`, queued jobs such as imports and notifications wait in the `jobs` table and never run.

4. Run the installer, and pick **PostgreSQL** when it asks which database to use:

   ```bash
   composer app-install
   ```

   It installs the Composer and pnpm packages, generates the app key, runs the migrations, builds the frontend and links storage. Answer yes to **Install demo data?** for sample records and test logins. SQLite is the installer's default, and the migrations fail on it.

5. Start the app:

   ```bash
   composer dev
   ```

   This runs the web server, the Horizon queue worker, the log tail and Vite together. When one of them stops, all four stop.

6. Open `http://localhost:8000/app`. With demo data, sign in as `owner@relaticle.test` with the password `password`.
::::

The tests read `.env.testing`, which connects to `relaticle_testing` as `root` with no password. If your PostgreSQL user differs, export `DB_USERNAME` and `DB_PASSWORD` in your shell before you run tests. Values in the shell take precedence over the file.

## Where code lives

Relaticle is a modular monolith. The CRM is in `app/`, and each self-contained subsystem is a package under `packages/` with the `Relaticle\<Name>` namespace.

| Path | Holds |
|---|---|
| `app/` | The CRM: models, actions, queries, the app panel, the REST API and the MCP server |
| `packages/Chat` | Rela, the built-in AI assistant |
| `packages/EmailIntegration` | Email and calendar sync |
| `packages/ImportWizard` | CSV imports |
| `packages/Documentation` | These developer guides and the help center |
| `packages/SystemAdmin` | The internal admin panel |
| `packages/OnboardSeed` | Sample data for new workspaces |
| `packages/Cloud` | The hosted business behind relaticle.com, under its own license |

Business operations are action classes in `app/Actions/<Domain>/`, and each has one `execute()` method. Reusable reads are query classes in `app/Queries/`. Controllers, Filament classes, Livewire components and MCP tools call them and keep no business logic. A plain Filament create or edit form with no side effects is the exception. PHPStan fails any other Eloquent write in those classes, apart from older files that `phpstan.neon` lists.

`packages/Cloud` loads only when `RELATICLE_CLOUD=true`, and the tests turn it on. Custom attributes come from the separate `relaticle/custom-fields` package.

## Check your change

While you work, format the files you changed and run the tests your change reaches:

```bash
vendor/bin/pint --dirty
composer test:affected
```

`composer test:affected` picks tests from the baseline CI records on `main`. `composer test:affected -- --plan` lists them and runs nothing. It also names changed files that coverage cannot place, such as `config/` and `routes/`, so pick their tests by hand. It refuses when the change reaches more than 60 test files or no baseline matches your checkout. Then run the test files you touched and the tests that use the classes you changed (`grep -rl 'ClassName' tests` finds them):

```bash
php artisan test --compact tests/Feature/Path/To/YourTest.php
```

Once, before you push:

```bash
composer test:refactor
vendor/bin/phpstan analyse
composer test:lint
composer test:arch
```

CI runs lint, rector, PHPStan, type coverage, the full test suite and the browser tests on every push to a pull request. Its `Tests` workflow decides whether a pull request can merge. Do not run `composer test`, `composer test:pest`, `composer test:pest:full`, `composer test:type-coverage` or `composer test:browser` to confirm a push. CI runs them on the commit you pushed.

When your change touches a page, run the browser tests that cover it in Chromium, then in WebKit:

```bash
pnpm exec playwright install chromium webkit
php artisan test --compact tests/Browser/Path/To/PageTest.php
php artisan test --compact tests/Browser/Path/To/PageTest.php --browser safari
```

## Write tests

- Tests live in the suites `phpunit.xml` declares: mostly `tests/Feature`, plus `tests/Browser`, `tests/Smoke`, `tests/Arch`, `tests/PHPStan` and `packages/Cloud/tests`. `tests/Evals` runs Rela on real models and costs money, so the `Tests` workflow never runs it. There is no unit suite, and `tests/Arch/TestSuiteIntegrityTest.php` fails a test file outside a declared suite.
- Test an action, service or enum through its real entry point: an API endpoint, a Filament resource or a Livewire component.
- A bug fix comes with a test that fails without the fix.
- Extend the test file that already covers the class before you create one.
- Declare every parameter and return type. CI fails below 100% type coverage.
- Migrations get no tests. They have an `up()` method only and target PostgreSQL only.

## Open a pull request

::::steps
1. Branch from `main`, and name the branch for the change, such as `feat/opportunity-stages` or `fix/import-encoding`.
2. Write conventional commit messages, such as `fix: keep the stage when an import updates an opportunity`.
3. Push the branch to your fork:

   ```bash
   git push fork feat/opportunity-stages
   ```

4. Open a pull request against `main` on `relaticle/relaticle`. Fill in the template: what changed, why, how you verified it, and its checklist. Add before and after screenshots for anything visual.
5. On your first pull request, accept the Contributor License Agreement. Post this comment on the pull request:

   ```text
   I have read the Relaticle CLA version 1.0 and I agree to it
   ```

6. Fix what CI reports and push again. A maintainer reviews every pull request.
::::

A pull request also follows these rules, and CI checks most of them:

- Wrap every user-facing string in `__()`. Run `php artisan lang:extract`, then add the German, Spanish and French values. PHPStan fails a hardcoded label, and `tests/Arch/TranslationsTest.php` fails a missing translation.
- No em-dash in code, copy, comments or commit messages. `tests/Arch/ConventionsTest.php` fails one in source and content files.
- Keep a pull request to one change.

## Troubleshooting

### `composer dev` stops right away

`composer dev` stops all four processes when one fails. Scroll to the first error, and check that PostgreSQL and Redis are running.

### The queue runs old code

Horizon keeps classes in memory until its worker restarts. Install `watchexec`, and `composer dev` restarts the worker after every PHP change in `app`, `packages`, `config` or `routes`. Without it, stop `composer dev` and start it again.

### Unable to locate file in Vite manifest

Run `pnpm run build`, or keep `composer dev` running so Vite serves the assets.

### `composer test:affected` asks you to sign in

Run `gh auth login`. The command downloads the test baseline through the GitHub CLI.

## Limits and what it can't do

| Limit | Detail |
|---|---|
| Database | PostgreSQL only. The installer offers SQLite by default, and the migrations fail on it |
| Full test suite | Runs in CI on every push to a pull request, never locally to confirm a push |
| `composer test:affected` | Needs the GitHub CLI signed in and `origin` on `relaticle/relaticle`. It refuses past 60 test files |
| WebKit browser tests | CI skips them on pull requests, so run them yourself for a page you changed |
| Demo data | The paid test logins get a subscription only when `STRIPE_SECRET` in `.env` is a Stripe test key. Without one, they have no subscription |
| `packages/Cloud` | Its license allows copying and changing it for development and testing. Production use needs an agreement with Relaticle |
| Merging | Needs an accepted CLA and passing checks. A maintainer merges |
