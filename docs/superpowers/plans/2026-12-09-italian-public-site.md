# relaticle.com in Italian Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Serve every marketing page, help page and developer guide on relaticle.com under `/it` in Italian, gated by the same tests that gate `de`, `es` and `fr`.

**Architecture:** Translations first (Cloud catalogue, then help and docs content), then one switch: `it` joins `marketing.locales`, which every route, hreflang, sitemap and switcher already reads. Tests that hardcode the language list gain `it`. The blog and the skills are outside this repository (see the spec).

**Tech Stack:** Laravel 12, Pest 4, PHP lang files and JSON catalogues, Markdown content with front matter.

**Spec:** `docs/superpowers/specs/2026-12-09-italian-public-site-design.md`

## Global Constraints

- Address: informal "tu", never "Lei" or "Suo". Matches `lang/it.json`.
- Record words: azienda, persona/persone, opportunità, attività (a task), nota, spazio di lavoro, membro, attributo personalizzato, record, casella di posta, token API, server MCP. Rela is never translated or inflected. "Cronologia" is the activity history.
- A key that `lang/it.json` already defines takes Davide's exact value in `packages/Cloud/lang/it.json` (`TranslationsTest` "gives a key both catalogues define the same value").
- Keep every `:placeholder`, HTML tag, Markdown link target, inline code span and plural `|` segment of the English value.
- No em-dash (U+2014) anywhere. In YAML front matter, no bare `: ` inside an unquoted value (it 500s every help page).
- Commits: conventional, lowercase, author `manuk.minasyan1@gmail.com`, no `Amp-Thread-ID` trailer (read each commit back).
- Never run the full suite locally; CI runs it.

## Review Focus

1. A dropped or renamed `:placeholder` in an Italian value. No repo test reads for it, so Task 1 and Task 2 run a scratch check that compares placeholder sets per key and per page, and delete the script after.
2. A Cloud key that `lang/it.json` also defines with a different value. Task 1 runs the drift test before the switch.
3. A help link without the `/it/` prefix, or a blog or image link that gained one. `HelpContentIntegrityTest` covers it once `it` is in the content dataset (Task 2).
4. An Italian page whose English body changed after drafting and was never stamped, which serves English under `noindex`. Task 2 stamps last, after all content edits.
5. English text left on an `/it` page from a literal in a view. The browser walk in Task 5 catches it, and the fix goes into the catalogue, never the view.

---

### Task 1: Cloud catalogue in Italian

**Files:**
- Create: `packages/Cloud/lang/it.json` (1,679 keys, same keys as `en.json`)
- Create: `packages/Cloud/lang/it/{billing,docs,inactivity,mail,marketing}.php` (mirror `de/`; `admin.php` stays English-only)

**Interfaces:**
- Produces: a complete `it` Cloud catalogue that Task 3's switch makes `TranslationsTest` check.

- [ ] **Step 1: Draft** in batches by file, and `it.json` in chunks of about 200 keys in file order, with the Global Constraints and the glossary in context. Drafters may run in parallel, one file or chunk each. Each chunk takes the German value only as a hint for intent, never as the source.
- [ ] **Step 2: Copy shared values.** For every key present in both `lang/it.json` and `packages/Cloud/lang/it.json`, set the Cloud value to the app value.
- [ ] **Step 3: Scratch placeholder check.** A script outside the repo compares, per key, the set of `:\w+` tokens, HTML tags and `|` count between `en` and `it`. Expected: zero mismatches. Delete the script.
- [ ] **Step 4: Run** `php artisan locale:diff it --lang-path=packages/Cloud/lang`. Expected: "Locale it matches en." (The Cloud root keeps no snapshot, unlike `lang/.snapshots`.)
- [ ] **Step 5: Review pass.** A fresh reviewer (not the drafting model) reads the strings of `marketing/home`, pricing, one comparison page and the billing and mail groups against the glossary, the "tu" rule and the writing rules. Apply findings that trace to those; list skipped ones in the PR body.
- [ ] **Step 6: Commit** `feat(i18n): translate the cloud copy into italian`.

### Task 2: Help and developer docs in Italian

**Files:**
- Create: `packages/Documentation/resources/content/it/{help,docs}/**` (71 pages, same paths as `content/de`)
- Modify: `tests/Feature/Documentation/Datasets/ContentLocales.php:7` to `['de', 'es', 'fr', 'it']`

**Interfaces:**
- Consumes: Task 1's Italian UI labels, for help articles that quote a button or menu name.
- Produces: stamped Italian pages that `DocsTranslationParityTest` and `HelpContentIntegrityTest` accept.

- [ ] **Step 1: Add `it` to the dataset, run** `php artisan test --compact tests/Feature/Documentation/DocsTranslationParityTest.php`. Expected: FAIL, "Missing from content/it" listing 71 pages.
- [ ] **Step 2: Draft** one category per drafter (12 categories, counts in the spec's source tree). Rules: title and description translated, front matter keys unchanged, `related:` keeps English ids, help links get `/it/`, image and blog links stay unprefixed, the API reference link stays English (`/developers/api`), quoted UI labels use the exact Italian value from Task 1 or `lang/it*.json`.
- [ ] **Step 3: Scratch link and placeholder check.** Compare per page the count of headings, links, code fences and inline code spans between `de` and `it`. Expected: equal. Delete the script.
- [ ] **Step 4: Stamp** `php artisan docs:stamp-translations --locale=it`. Expected: one line per page, 71 lines.
- [ ] **Step 5: Run** `php artisan test --compact tests/Feature/Documentation --parallel --processes=4`. Expected: PASS, including `DocsTranslationParityTest`, `HelpContentIntegrityTest` and `DocsUrlIntegrityTest` for `it`.
- [ ] **Step 6: Review pass** as in Task 1 Step 5, on two help articles and one developer guide.
- [ ] **Step 7: Commit** `feat(i18n): translate the help and developer docs into italian`.

### Task 3: Turn on Italian for the public site

**Files:**
- Modify: `packages/Cloud/config/marketing.php:8` to `'locales' => ['en', 'de', 'es', 'fr', 'it']`
- Modify: `packages/Cloud/tests/Feature/Marketing/LocalizedPagesTest.php`: remove "serves no public page under a language only the app speaks" (line 119); add `'it' => url('/it/pricing')` before `x-default` in "emits hreflang for all four languages" and rename it "emits hreflang for every language"; `it` in the `prefixes` dataset (line 56), the dataset at line 238, the switcher order at line 325 and the loop at line 524
- Modify: `packages/Cloud/tests/Feature/Docs/HelpRoutesTest.php` (lines 77, 98, 121, 291, 376), `packages/Cloud/tests/Feature/Docs/MarkdownResponseTest.php:45`, `tests/Feature/Documentation/DocFactsTest.php` (212, 521), `tests/Browser/Marketing/DocsLayoutTest.php:125`: add `'it'`, or read `LocalizedUrl::locales()` where the list is all site languages including `en` (builder's call per file)

**Interfaces:**
- Consumes: Tasks 1 and 2.

- [ ] **Step 1: Change the config only, run** `php artisan test --compact tests/Arch/TranslationsTest.php`. Expected: PASS, now with a `it packages/Cloud/lang` row.
- [ ] **Step 2: Update the test lists** above. The hreflang case asserts the `it` entry, so it fails if the switch is reverted.
- [ ] **Step 3: Run** `php artisan test --compact packages/Cloud/tests/Feature/Marketing --parallel --processes=4`, then the same for `packages/Cloud/tests/Feature/Docs` and `packages/Cloud/tests/Feature/Blog`. Expected: PASS. A blog test that expects a language's nav link may need `it` only where Italian posts exist; `LocalizedUrl::blogLocales()` hides the Italian blog until a post is published.
- [ ] **Step 4: Run** `php artisan test --compact tests/Browser/Marketing/DocsLayoutTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(i18n): serve the public site in italian`.

### Task 4: Glossary and the SEO merge rule

**Files:**
- Modify: `docs/i18n.md`: five languages in the intro and "The public site" bullet (`/de`, `/es`, `/fr`, `/it`); address line gains Italian "tu"; Italiano column in both glossary tables; MCP server line gains "server MCP"
- Modify: `.ai/guidelines/relaticle/workflow.md:26-27`: "and the four `packages/Cloud/lang/*.json` files" becomes "and the `packages/Cloud/lang/*.json` files"
- Modify: `AGENTS.md`, `CLAUDE.md`, `GEMINI.md` (compiled)

- [ ] **Step 1: Edit** `docs/i18n.md` and the guideline.
- [ ] **Step 2: Compile** `php artisan boost:update`, keep only the hunk for this rule in `AGENTS.md` and `CLAUDE.md` (revert any unrelated skill drift boost writes), then `cp AGENTS.md GEMINI.md`.
- [ ] **Step 3: Run** `php artisan test --compact tests/Arch/ConventionsTest.php`. Expected: PASS (it fails when the compiled files drift or a file holds an em-dash).
- [ ] **Step 4: Commit** `docs(i18n): add italian to the glossary and the seo merge rule`.

### Task 5: Walk, pre-push loop, pull request

- [ ] **Step 1: Walk** with agent-browser under `/it`: homepage, `/it/pricing`, one comparison page, `/it/help`, one help article, one developer guide, light and dark, plus 390px for the homepage; then the same pages in WebKit for the homepage and one help article. Screenshot into `.amp/in/artifacts/`. Any English on screen is a missing key: fix it at its source and re-run Task 1 Step 4.
- [ ] **Step 2: Confirm** the switcher lists "Italiano", `/it` sets the `locale` cookie, and signing up from `/it` lands in an Italian app.
- [ ] **Step 3: Pre-push loop:** `vendor/bin/pint --dirty --format agent`, `vendor/bin/rector --dry-run`, `vendor/bin/rector --config=rector-tests.php --dry-run`, `vendor/bin/phpstan analyse`, `composer test:lint`, `composer test:arch`.
- [ ] **Step 4: Pre-merge gate:** the skill updates (dotfiles commit, `amp-skills-sync`) are merged and synced, per the spec's "Before merge" section. Check before asking for the merge.
- [ ] **Step 5: Push and open the PR** with the full body per the global PR rules. Name the post-deploy steps: blog run, prod sitemap regeneration, the Davide review request (draft shown first). Push and merge need the founder's word.
