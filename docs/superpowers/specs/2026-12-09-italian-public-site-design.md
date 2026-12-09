# relaticle.com in Italian

Date: 2026-12-09. Status: design, decisions made by Manuk on 2026-12-09 (full parity, ship before native review, widen the
`relaticle-seo` merge rule, skills learn Italian before merge), waiting for approval of this document.

## Why

PR #1344 (Davide Marchetto, merged 2026-12-09 as `0accbe9`) made Italian the app's fifth language. The public
site still stops at English, German, Spanish and French: `marketing.locales` in
`packages/Cloud/config/marketing.php` leaves `it` out, so an Italian visitor reads the site in English and then
lands in an Italian app. This closes that gap, the same way November's rollout closed it for the other three
(`docs/superpowers/specs/2026-11-17-interface-languages-design.md`).

Evidence, Search Console 2026-11-20 to 2026-12-07: Italy sent 11 clicks from 139 impressions. The `/de`, `/es` and
`/fr` trees together earned 39 of 344 clicks, most of them on translated blog posts and the AI pages.

## Goals

1. Every marketing page, help page and developer guide answers at `/it/...` in Italian, with hreflang alternates,
   sitemap entries and an "Italiano" entry in the language switcher.
2. Every published English blog post gets an Italian version, and every new post gets one from now on.
3. An Italian visitor who signs up lands in an Italian app without touching a setting (already true once the site
   sets the `locale` cookie under `/it`, as it does for the other three).
4. New English copy keeps Italian current: `TranslationsTest` and `DocsTranslationParityTest` fail any English key
   or page that ships without its Italian version, as they do for `de`, `es` and `fr`.

## Non-goals

- Any language beyond Italian.
- A native-speaker review before merge. Decided by Manuk: the PR ships on agent drafts and agent review. Davide is
  asked afterwards to review, and his fixes arrive as small PRs, the way native speakers improve German today.
- Everything `docs/i18n.md` already keeps English: the system admin panel, MCP tool descriptions, API error bodies,
  the OpenAPI spec, `llms.txt`, legal text (legal pages get the one translated notice line the other languages have).

## Anti-goals

- A mixed-language Italian page: Italian chrome with an English help body, or the reverse.
- Italian copy that disagrees with the app: a different word for a record, or the formal "Lei" where the app says "tu".
- `/it` pages live before their content exists. The switch and the translations land in the same PR.
- Changing any existing English, German, Spanish or French URL.

## Approach

Considered:

| | Approach | Trade-off |
|---|---|---|
| A | Repeat November: one PR with the switch, the Cloud catalogue and the help and docs pages, then the blog through the `relaticle-ink` translate pipeline after deploy | Proven on 1,679 strings, 71 pages and 114 posts. One large translation diff nobody reads line by line |
| B | Ship marketing pages first, help served in English under `noindex` | Faster, but an Italian visitor clicks Help and gets English (anti-goal 1) |
| C | Translate at request time with a model | No files to review, no `locale:diff` gate, cost per page view, nothing for search engines to trust |

Picked: A, by Manuk ("full parity", option 1). B breaks anti-goal 1; C has no reviewable artifact and no CI gate.

## Decided

- Full parity: marketing, help, developer docs and every published blog post. Older posts included.
- Ship without waiting for Davide. Ask him afterwards.
- Address: informal "tu", matching the app. (My call from Davide's catalogue; Manuk did not object.)
- Record words come from the app's Italian: azienda, persona/persone, opportunità, attività, nota, spazio di lavoro,
  attributo personalizzato, server MCP. Rela stays Rela.

## What the PR contains (this repository)

1. `packages/Cloud/config/marketing.php`: `'locales' => ['en', 'de', 'es', 'fr', 'it']`. Everything that reads
   `LocalizedUrl::locales()` follows: routes, hreflang, sitemap, switcher (names come from `Locale::getDisplayLanguage`,
   so "Italiano" needs no string), docs search export, the docs MCP tools' locale enums, ink's locale list.
2. `packages/Cloud/lang/it.json` (1,679 keys) and `packages/Cloud/lang/it/{billing,docs,inactivity,mail,marketing}.php`,
   mirroring `de`. `admin.php` stays English-only as it is for `de`. `TranslationsTest` then runs its Cloud row for
   `it` without a code change, because `cloudSiteLocales()` reads the config.
3. `packages/Documentation/resources/content/it/{help,docs}/**`: the 71 pages, same paths as `de`, links carrying
   `/it/`, images and blog links unprefixed, `related:` keeping English ids, anchors re-slugged from the Italian
   headings. Then `php artisan docs:stamp-translations --locale=it`, or every page serves English under `noindex`.
4. Tests that hardcode the three languages gain `it`: `tests/Feature/Documentation/Datasets/ContentLocales.php`,
   `LocalizedPagesTest` (`prefixes` dataset, the hreflang order assertion, the loop at line 524),
   `HelpRoutesTest`, `MarkdownResponseTest`, `DocFactsTest` (lines 212 and 521), the "emits hreflang for all four
   languages" case and the dataset at line 238 in `LocalizedPagesTest`, and
   `tests/Browser/Marketing/DocsLayoutTest.php:125`. `LocalizedPagesTest`'s "serves no public page under a
   language only the app speaks" case loses its premise: it is removed, since no app-only language remains. Each
   hardcoded list the builder finds is a candidate to read `LocalizedUrl::locales()` instead; the builder decides
   per file, keeping the diff small.
5. `docs/i18n.md`: five languages, an Italian column in both glossary tables, the "tu" rule in the address line,
   Italian in the Spanish-style list of settled words only where Italian has the same ambiguity.
6. The `Workspace` reserved slugs, the Open Graph locale and the help search stop words already include `it` (#1344).
   Nothing to do.
7. `.ai/guidelines/relaticle/workflow.md` line 27: the `relaticle-seo` merge rule says "the `packages/Cloud/lang/*.json`
   files" instead of "the four". Decided by Manuk on 2026-12-09. Then `php artisan boost:update` (keeping only this
   hunk, since boost drifts unrelated skills) and copy `AGENTS.md` to `GEMINI.md`, or `ConventionsTest` fails.

## Before merge (outside this repository)

The day this merges, an SEO copy edit that writes only four translations fails `TranslationsTest`. So the skills
learn Italian first, decided by Manuk on 2026-12-09:

- `relaticle-seo`: `LANG_FILES` in `bin/gate.py` gains `packages/Cloud/lang/it.json`, the "four languages" wording
  and checks follow, `bin/tests/test_gate.py` covers it, and `references/site.md` and `references/run.md` name Italian.
- `relaticle-ink`: `LANGS` in `bin/translate/common.py` gains `it`, `CHIP` and `TAGLINE` in `stage.py` get Italian
  values, and `SKILL.md`, `references/translate.md`, `translate-brief.md` and `translate-agent.md` carry the Italian
  glossary and the "tu" rule.
- Dotfiles commit and push, then `~/dotfiles/bin/amp-skills-sync` (`--dry-run` first).

Between deploy and the blog run, `LocalizedUrl::blogLocales()` and `MarketingNavigation` keep the Italian blog out
of the navigation and the switcher until an Italian post is published, so no empty `/it/blog` is linked.

## After deploy (outside this repository)

- Blog: `relaticle-ink`'s translate pipeline, already taught Italian before merge. One Sonnet draft per post,
  `check.py`, two Codex rounds through `rv.py` (one at a time: parallel reviews hit 429), staged, one post published and verified live
  first, then the rest. About 49 posts.
- `php artisan app:generate-sitemap` on prod after publishing, so the Italian posts list the same day.
- A comment on #1344 or a new issue asking Davide to read the Italian site, naming the homepage, pricing, one
  comparison page, the glossary and two help articles as the places to start. Draft shown to Manuk before posting.

## Verification

- `php artisan locale:diff it` clean; `TranslationsTest`, `ConventionsTest`, `DocsTranslationParityTest`,
  `HelpContentIntegrityTest` and the edited Cloud test files pass locally; full suite on CI.
- agent-browser walk under `/it`: homepage, pricing, one comparison page, help index, one help article, one developer
  guide, light and dark, plus 390px for the homepage. Any English on screen is a missing key fixed at its source.
- One Pangram score on an Italian sample, reported, as the ink pipeline does for every run.

## Left to the builder

Batch sizes and agent split for drafting, the order of commits inside the PR, whether a hardcoded test list becomes
`LocalizedUrl::locales()` or gains `it`, and Italian anchor slugs.
