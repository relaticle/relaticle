# Workflow

## Decisions

- For design decisions, present numbered/lettered options with a comparison
  matrix and one clear recommendation. Batch independent questions so they can
  all be answered in a single message; expect one-character answers.

## Guidelines pipeline

- `CLAUDE.md`, `AGENTS.md`, and `GEMINI.md` are compiled artifacts. Edit the
  sources in `.ai/guidelines/relaticle/`, then run `php artisan boost:update`
  and copy `AGENTS.md` to `GEMINI.md` (boost does not write it). Never edit the
  compiled files directly; `tests/Arch/ConventionsTest.php` fails when they drift.
- Every session loads the compiled files in full, so a source there holds only rules that any task
  needs. A rule for one area goes in `.ai/rules/<area>.md`, with the globs it covers under `paths` in
  the front matter. `php artisan boost:index-rules` rebuilds `.ai/rules/index.md` from those globs. A
  file without `paths` gets no row, and nothing loads it. No test reads for this, so a reviewer does.
- A bundled Boost line that contradicts a rule here is deleted, never argued with.
  Copy the bundled file to the same path under `.ai/guidelines/` and delete only that
  line: `.ai/guidelines/php/core.blade.php` replaces Boost's `php/core`.
  `tests/Arch/ConventionsTest.php` pins each deleted line and fails when Boost changes
  the file, so the copy is refreshed instead of going stale. An override never adds
  text. Project rules go in `.ai/guidelines/relaticle/` or `.ai/rules/`.

## Releases

- Merge to main and tag only on explicit instruction, never on your own. One standing instruction
  exists (founder, 2026-12-02): the `relaticle-seo` skill merges its own pull request when it
  changes only copy in existing marketing views, `competitor-facts.php` and the
  `packages/Cloud/lang/*.json` files, never a protected page (home, pricing, security, terms,
  privacy) and never a test. Every check on the head commit is green first, and it merges at most
  three a day. The skill's own gate enforces this, and no test in this repository reads for it.
  It never tags and never starts a deploy.
- Security fixes to dependencies come from Dependabot security updates (`.github/dependabot.yml`),
  one pull request per ecosystem group, and a person merges and releases them like any other.
  Packagist can list a Composer advisory hours or days before GitHub's advisory database. Then
  Oh Dear's `SecurityAdvisoriesCheck` (`HealthServiceProvider`) alerts first, and a person runs
  `composer update <package> -W`, which skips versions with advisories, and opens the pull request.
- A release that fixes a vulnerability also raises `RELATICLE_MINIMUM_SAFE_VERSION` on relaticle.com,
  so self-hosted installs below it show the red notice. Release notes cannot carry this, because
  they are generated and `fix(security)` also covers CSP tweaks. No test reads for it
- A pull request that renames or removes Livewire state an open tab still sends, such as a form's
  state path or a public property, also moves the default of `release_token` in `config/livewire.php`
  to the next letter (`'a'` to `'b'`). relaticle.com and manual installs set no `APP_VERSION`, so that
  default is their token. Without the change, a tab opened before the deploy can save empty values over
  a record. Leave the letter alone otherwise, because each change makes every open tab ask for a
  reload. Docker images use their version instead. No test reads for it
- Procedure: merge → `git checkout main && git pull` → confirm local and remote
  parity (`git log origin/main..main` and the reverse are both empty) → tag
  `vX.Y.Z` (minor for features, patch for fixes) → `git push origin <tag>`.

## Issues and milestones

- Milestones are **product themes, never releases**, and never carry a version
  number. Releases are cut from merged PRs and land continuously, so a milestone
  can never track a version: naming them `vX.Y` guaranteed drift, and it did.
  `v3.5.0` shipped the chat rebuild and MCP work while the `v3.5` milestone held
  one unstarted issue that did not ship.
- The live themes are `Infrastructure & Data`, `Integration Platform`,
  `User Experience`, `Billing & Monetization`, and `AI Intelligence`. Each carries
  its scope in its GitHub description. Put a new issue in the theme it belongs to;
  do not re-sync milestones with release tags.
- Milestones carry no due dates. A theme is not time-boxed, and a permanently
  overdue date trains everyone to ignore the field.
- Every issue gets a milestone, an issue type (Bug, Feature, or Task), and a
  Roadmap project status (default Todo). Ask which milestone before choosing one.
  Issue type is set with the GraphQL `updateIssue` mutation and `issueTypeId`;
  `gh issue edit` does not support it.

## External communication

- PR/issue comments, Discord replies, and any other outbound text: show the
  draft and wait for an explicit "post" before publishing.
- Never claim a product capability (in PR bodies, replies, docs) without
  verifying it works in the current codebase. Feature claims must be backed by
  code or a browser repro.
