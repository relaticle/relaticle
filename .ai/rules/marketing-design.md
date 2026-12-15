---
paths:
  - 'packages/Cloud/resources/views/marketing/**'
  - 'packages/Cloud/resources/views/components/marketing/**'
  - 'packages/Cloud/resources/css/cloud.css'
  - 'packages/Cloud/resources/js/motion.js'
---

# Marketing design system

The marketing site is a framed grid: one `max-w-6xl` frame with continuous hairline rails, flat
cells inside it, depth from a surface ladder instead of shadows, and real product UI at 1:1 scale.
Every page the guest layout renders is built on it: the marketing pages, the blog and the 404 page. No test reads
for these rules, so a reviewer reads for a hand-rolled section, a raw gray pair, or a heading class
outside the roles.

## Tokens (`packages/Cloud/resources/css/cloud.css`)

| Token | Light | Dark | Use |
| --- | --- | --- | --- |
| `rail` | gray-200 | white 10% | `bg-rail gap-px` grids, `border-rail` frame lines |
| `surface` | white | gray-950 | every cell |
| `tint` | gray-50 | gray-900 | cells that hold product UI, link hover |
| `highlight` | primary-50 at 60% on white | primary-500 at 8% on gray-950 | the recommended plan's column in a comparison table |

Three treatments sit on top of the tokens. A page has at most one dark moment: the `closing-band` on
the homepage, `/ai` and `/email-and-calendar`. `bg-hero-panel` is the
gradient in the logo's colours under the homepage hero's product window
only; it never carries copy. `bg-cta-band` is the closing band's surface. `bg-warm` is a static radial wash for the
human moments (the homepage email visual), never behind body text.

`bg-dots` is a 20px dot texture for the `tint` cells that hold product UI, so a mock has something to
sit on. It never sits behind marketing copy. On `/ai` the showcase visuals and the Control cells use it.

`highlight` is mixed opaque, so a sticky table header and the cells under it carry the same colour.
It marks one column on a page and never sits behind a whole section.

Cells inside a `gap-px` grid stay opaque. A translucent fill lets the rail color show through and
turns the cell gray in dark mode. `canvas` is taken by the Scribe theme, which is why the third
token is `tint`.

## Hero system and stages

A product visual sits on a `stage` inside the rails: a rounded frame with a 1px ring, lit by soft
light in the logo's colours (`glow-indigo`, `glow-violet`, `glow-sky`), never by a pattern laid over
it. `stage` takes `light` (`seam`, `corners`, `inside`, `around`, `center`), `dots` for a radially
faded dot field, and `:frame="false"` for light with no frame. Full-width bands and gutter textures
were tried on 2026-11-08 and removed: a slab under the rails cut the gradient into three strips.

The `hero` component composes the copy and the visual three ways: `layout="stack"` (copy above,
centred or `align="start"`, `glow` adds a light rising behind the buttons), `layout="stage"` (copy
and visual on one stage) and `layout="split"` (copy left, visual right in the first screen from `xl`, stacked below it). Each
product page takes a different composition, so no two read as copies:

| Page | Composition | Stage |
| --- | --- | --- |
| `/ai` | `stage` | `inside` light on `tint` |
| `/crm-for-*` | `stack`, centred, `glow` | `seam` light on `tint` |
| `/self-hosted` | `stack`, `start` | `corners` light on `tint` |
| `/email-and-calendar` | `split` | `around` light on `tint` |
| `/ai-native-crm` | `stack`, centred | `dots` on `tint` |
| `/pricing` | `stack`, centred, the plan cards as the visual | `seam` light and `dots` on `tint` |
| homepage story | a `frame` section | `center` light on `tint`, dots inside |

The homepage hero keeps its own rounded `bg-hero-panel` outside the rails, and no other page copies
it. 19 product pages measured on 2026-11-08 (Linear, Stripe, Raycast, Resend, Attio, Intercom)
put the product in the first screen on a frame or soft light; that is the bar. No test reads this,
so a reviewer reads for a product page that repeats another's composition or a visual with no stage.

## Product mocks

A mock is the app's own screen, cropped. Build it from the running app, never from another mock or
from memory. On 2026-11-23 a company list drawn from the `/ai` list mock reached review with bars the
app does not have, and its hand-written Spanish chip read "en los próximos" where the app says
"en menos de".

- Open the real screen in the local app with seeded data and screenshot it before writing markup.
  Review the mock beside that screenshot.
- Keep the screen's rows in the app's order: the title row with Ask Rela, the view row, the Sort and
  Filter row, then the content.
- Measure each part in the browser (height, radius, font size, gap) and match it. The board is 300px
  columns 12px apart, 48px when collapsed, with 276px cards and 20px badges
  (`--_column-width` and `--_collapsed-width` in Flowforge's `flowforge-modern.css`). A list row is
  41px, a toolbar button 32px, a filter chip 28px.
- A mock crops and never rescales. It may drop the sidebar, rows and toolbar buttons. When the
  columns do not fit at 300px, collapse the empty ones as the app does, or let the board scroll.
- Every label the app renders comes from the app's own language key, so the German, Spanish and
  French pages read as the app does: `filament/panel.tables.filters.*`,
  `filament/panel.tables.views.*`, `filament/resources/{company,opportunity}.*`,
  `flowforge::flowforge.add_card`, and `formats.iso.date_without_year` for a card date. Only sample
  data lives in `packages/Cloud/lang`: record names, stage names, attribute names.
- Icons come from their owner: `CustomAttributeType::icon()` for an attribute column, `lucide-table-2`
  and `lucide-square-kanban` for the list and board view tiles.
- Dates are computed from today, so a mock never goes stale.

A mock of an app screen is built from the shared components in `components/marketing`, never from
page markup: `app-screen` (the title, view and filter rows), `app-board` (the opportunities board),
`app-list` (a record list, with select badges and linked records), `app-plan` (the plan card, single
and batch steps) and `chat-plan` (a message with its plan under it). Rela's side panel has its own:
`rela-panel` and `rela-panel-header` (the panel and its header row), `rela-composer` (the empty message
box), `rela-dock-field` (a field row on a single-record card), `rela-receipt-line` and `rela-settled`
(the lines a decision leaves) and `rela-records` (the table a read renders). A page passes its sample
data and nothing else, so a fix to a component reaches every page that shows that screen. No test reads a mock
against the app, so a reviewer opens both and compares them.

Words and options come from the class that owns them in the app: `ProposalEntity` for card titles,
verbs and receipt verbs, `OpportunityField` and `TaskField` for attribute names and option colors.
A proposal docks where the message box was, and the box stays hidden until the visitor decides. After
the decision the app resumes the turn, so Rela's next reply follows the receipt. Only a create card offers
the edit pencil (`ProposalCard::editableCodesOf()`), so a mock that demos fixing a field shows a create.

## Type roles

| Role | Utility | Where |
| --- | --- | --- |
| Display | `type-display` | the page's `h1` |
| Title | `type-title` | section headings, through `frame-header` |
| Lead | `type-lead` | the sentence that opens a showcase or a cell |
| Label | `type-label` | mono uppercase labels at 11px, through `eyebrow` |
| Prose | `type-prose` | marketing sentences in a text cell: showcase facts, step and capability descriptions, FAQ answers |

`type-label` is 11px, Apple's HIG minimum; a label is never large text, so it needs 4.5:1.
`type-prose` is 16px at 1.6 with a `66ch` cap (USWDS 16px floor, Baymard's 50 to 75 characters,
WCAG 1.4.12). A `text-sm` sentence in a text cell is the drift a reviewer reads for. Small print
under a button stays `text-sm`.

A heading is two-tone: the claim in `gray-950`, the continuation in `text-gray-500 dark:text-gray-400`.
Keep the continuation to one short clause.

Headings step down one level at a time: the hero's `h1`, then an `h2` before any `h3` (WCAG 1.3.1).
A card grid inside the hero has no section heading, so a label that already names it becomes the
`h2` (the `/ai-native-crm` checklist), or the grid gets an `sr-only` one (`/alternatives/attio`).
The `PublicPagesTest` case "steps the headings of :path down one level at a time" fails a skipped
level. A new marketing page joins its dataset.

## Colour and contrast

Text meets 4.5:1, large text (24px, or 18.7px bold) 3:1, and control edges and states 3:1 (WCAG 1.4.3,
1.4.11). In light mode body text is `gray-700` or darker and secondary text `gray-500` or darker:
`gray-400` on white is about 2.5:1 and never carries marketing copy. In dark mode body text is
`gray-200` and secondary text `gray-400`: `gray-500` on `gray-950` is about 4.2:1 and fails under
24px. Icons may stay `gray-400`. Product mocks mirror the app at 1:1 and keep its grays, so this rule
does not reach them, but WCAG does. No test reads contrast, so a reviewer measures it in both themes.

## Header offset

`--header-height` in `cloud.css` is the fixed header's `h-16`. Pages that render `#main-header`
get `scroll-padding-top` of the header plus `1.5rem` on `html`, so an anchor jump or a focused element
never lands under the header (WCAG 2.4.11). Anchored sections carry no `scroll-mt` of their own, or the
two offsets add up. The docs shell has its own sticky header and its own margin, and the rule does not
reach it. Change the header height and the token together. `html` also carries `bg-surface` and
`color-scheme`, so overscroll and form controls follow the theme.

## Components (`components/marketing`)

- `hero`: the stack every page opens on, centred on the product pages and left-aligned (`align="start"`)
  on the rest: the eyebrow, a two-tone `type-display` headline
  capped at `max-w-3xl`, the `aside` (one subline under 25 words, the buttons, a small-print line)
  capped at `max-w-2xl`, then the page's visual in the hero's `visual` slot, composed as the Hero system section says. The
  headline runs two lines at 1440 and its gray continuation is one short clause. The subline says
  what the page is for; how to use the visual is said inside the visual, as the checklist's
  "Tick what your CRM does today" does. On a product page that visual cell is the page's signature,
  interactive when the page's job is: the install configurator on `/self-hosted`, the checklist on
  `/ai-native-crm`, the ask gallery on `/crm-for-{assistant}`. A static screenshot there is the drift
  a reviewer reads for. This shape was chosen on 2026-11-06 over the split hero (headline left,
  paragraph right): no site in the ten-site gallery uses a bottom-aligned split, the stack feeds a
  wide centred panel on one reading axis, and it is the homepage's and `/pricing`'s own shape. The
  argument pages (`/security`, `/compare/*`, `/alternatives/*`) and the utility pages (`/contact`,
  `/press`, the legal pages) pass `align="start"`: the same stack, left-aligned, with the page's opening
  paragraph as the subline. The visual cell under it is a row of cells on the rails (the security
  answers, the ownership points), or nothing.
  The homepage hero is built from the same parts with the open-source pill above the headline, Claude
  and ChatGPT in plain text and Rela as the only chip, and the demo on a rounded `bg-hero-panel` that
  sits outside the rails, with joined tabs on a `mac-window`. Its copy gaps are 32, 20, 28 and 16px,
  so the product window starts near 660px at 1440x900. The demo plays once per visit and again on
  each return to its tab. Nothing in the hero loops: a looping badge was removed for WCAG 2.2.2.
- `mac-window`: the browser chrome around a full app screen (traffic lights, a gray frame, a white
  inner panel). The homepage demo and the `/ai` playground use it. An optional `address` slot puts a
  URL in the title bar, which `/self-hosted` binds to the address the visitor types. A record fragment
  such as `record-emails-mock` keeps the plain `window`.
- `closing-band`: the page's ending and its one dark moment on the homepage, `/ai` and
  `/email-and-calendar`: a 48px spacer row, then a dark band the page above hangs into as a tab, a
  two-tone `type-title`, an optional `lead`, buttons in the slot (Start for free and Get in touch by
  default) and the trial note. Never two dark moments on one page.
- `frame`: a section with rails. Everything below the hero sits in one.
- `frame-header`: label plus two-tone title, left-aligned. Copy stays under two lines at 1440px.
- `showcase`: a text cell (label, lead, one link) beside a `tint` cell holding product UI, with an
  optional `figure` caption at the cell's top left, unused on the homepage. `facts` takes up
  to three short lines, rendered as hairline rows under the lead; each names something the help docs
  describe. A prop is never named `loop`: Blade's own `$loop` overwrites it after the
  facts `@foreach`.
- `board-mock`: `app-board` with sample data, with a card that `motion.js` drags to the next stage. `app-board`
  carries the hooks the drag needs: a column's `count` before and after, a card's `attributes` and a column's drop
  `slot`. The hero tab and the press page keep the screenshot.
- `window`: the frame around a product fragment.
- `app-screen`, `app-board`, `app-list`, `app-plan`, `chat-plan`: the app's own screens, rebuilt from the live
  markup. The Product mocks section says how to build and check them.
- `chat-window`: a `window` under `rela-panel-header`. Every chat fragment in the `/ai` showcases sits
  in one, so they read as the same product.
- The `/self-hosted` hero is that page's signature: an install configurator
  (`partials/self-hosted-install.blade.php`). A light terminal `window` holds the guide's quick start
  with an `APP_KEY` and `DB_PASSWORD` the browser generates through `crypto.getRandomValues`, and an
  address field that rewrites `APP_URL` and the URL in the `mac-window` behind it, which shows the
  board from a real screenshot. From `xl` the terminal overlaps the window and the board is cropped
  to a legible scale; below `xl` the two stack. Long commands wrap rather than clip. The server renders the `$(openssl ...)` form, so the markup stays
  runnable shell without JavaScript, and Copy puts commands only on the clipboard. The terminal is
  never dark in light mode, so the band stays the page's one dark moment.
  `tests/Browser/Marketing/SelfHostedInstallTest.php` pins the secrets, the address and the clipboard.
  Below it, the six containers come from `compose.yml`, and every number in the page comes from the
  self-hosting guide.
- The `/ai-native-crm` hero is that page's signature: a self-scoring checklist
  (`partials/ai-native-checklist.blade.php`). Five checks, a toggle per check for the visitor's own CRM
  with a live "x of 5" readout, and Relaticle's answer beside each with a link to the page that proves
  it. `tests/Browser/Marketing/AiNativeChecklistTest.php` pins the score and the toggles.
- The `/pricing` signature is a team cost calculator (`partials/pricing-team-cost.blade.php`) in its own
  frame under the plan cards. A team-size slider and a per-seat price redraw three bars: a per-seat CRM,
  Cloud Pro and Cloud Scale, each per month billed yearly, and one sentence states the yearly difference or
  the team size where Cloud Pro becomes cheaper. The default seat price is `CompetitorFacts::medianSeatPrice()`
  over every product with a `seat_price`, and the footnote names the count, never a product. The server
  renders the default state, and the bars animate `clip-path` only. It renders only while billing is on.
  `tests/Browser/Marketing/TeamCostCalculatorTest.php` pins the prices, the verdict and the break-even line.
- The `/pricing` comparison shows only where the plans differ. What every plan includes sits on one
  "On every plan" line above the table, the rows carry no group headings, and the recommended plan's
  column takes `highlight` from the sticky header down. Self-hosting is not a column: it has its own row
  under the plan cards.
- The `/crm-for-{assistant}` hero is an ask gallery (`partials/assistant-playground.blade.php`): four
  asks as tabs, each showing the assistant's reply with the Relaticle tool it called, and for a write
  the record it produced with the assistant's actor chip. The client is fixed to the page's assistant,
  and the ChatGPT page prefixes every ask with `@Relaticle`. It carries no copy button, because the
  ChatGPT page must render no clipboard call. `tests/Browser/Marketing/AssistantPlaygroundTest.php`
  pins the tabs and the prefix.
- The `/ai` hero is that page's signature: a table view with Rela's side panel docked beside it, as the
  app renders it at 420px in a 640px frame, with the example asks as tabs above the window. An approved proposal changes
  the row in the list, because `ListOpportunities`, `ListPeople` and `ManageTasks` re-render on
  `ai-write-completed`. The Pipeline board and a record page do not re-render, so the hero never shows
  either changing live. Below `lg` only the panel shows, as the app covers the page on a phone.
  `tests/Browser/Marketing/AiPlaygroundTest.php` pins the rows, the receipt and the hidden message box.
- The 404 page stays plain: "Error 404" alone in a thin row above a rail, then the headline with generous
  space around it, one sentence (the suggestion when `MarketingNavigation::closestTo()` finds one) and at
  most two buttons, then the popular pages as linked cells. It carries no illustration; a drawn mark
  next to the header logo read as a second logo.
- `theme-image`: a light and a dark WebP of a real app screenshot. The server renders the light
  `srcset`, and Alpine swaps in the dark one when the page is dark or turns dark. It lazy-loads unless
  `loading="eager"` is passed, which a hero image needs, because the LCP image is never lazy-loaded.
  An eager image in dark mode therefore downloads both files.
- `actor`: the You, Rela, Claude, ChatGPT and Mailbox chips, in `sm` and `lg`. They are the site's
  signature: every place that shows who did something uses them, and nothing else uses those colors.
  ChatGPT stays neutral gray, as the works-with strip draws it, and differs from You by its icon. A
  chip marks an actor in a story, never a tool in a sentence: the hero names Claude and ChatGPT in
  plain text and keeps Rela as its one chip.
- The four-hands story (`home/partials/story.blade.php`, `story-record.blade.php`): the Northwind
  record in the middle, the four actors around it on dashed wires. `motion.js` `playStory()` reveals
  each actor, sends a pulse along its wire and writes its fields, with the stage moving from Proposal
  to Negotiation to Won, inside 5 seconds. On phones the wires hide and the record shows its end state
  above the cards.
- `record-emails-mock`: a record's Emails and Meetings tabs, mirroring the shipped UI. The two tabs are
  real tabs a visitor can switch; meeting dates are computed from today, so the mock never goes stale.
- `quote`: a named customer quote in a `figure`, with name, role and company in the caption. The
  name links to a public source when one exists.
- `logo-wall`: customer logos on the rails. It renders nothing when it gets no logos.
- `copy-line`: one command or URL in mono with a Copy button. The value stays readable text and an
  optional plain link follows it, so the step works without JavaScript.
- `stat`: one number in `type-title` over a `type-label`, linked to the page that proves it.
- Customer proof: `packages/Cloud/config/marketing.php` holds it, read as `config('marketing.testimonials')`
  and `config('marketing.logos')`. A testimonial is `['quote' => string, 'name' => string, 'role' =>
  string, 'company' => string, 'url' => ?string, 'avatar' => ?string]`. A logo is `['name' => string,
  'src' => string, 'url' => ?string]`. `src` and `avatar` take a public URL or a path from the
  repository root such as `resources/images/customers/acme.svg`, which `Vite::asset()` resolves. Add
  an entry only with the customer's permission; both lists stay empty until then, and the
  customer-voices section renders nothing.
  A testimonial with an optional `'slot' => 'board'`, `'rela'` or `'agents'` also renders beside the
  matching homepage feature showcase, through the showcase's `quote` prop. A `src` or `avatar` that is not a URL must live under `resources/images/`, which `app.js` globs into the Vite manifest, and needs `pnpm run build` before it renders; any other path throws a manifest error and breaks the page. Public URLs need no build.

## Header and footer

The header and footer sit on the same `max-w-6xl` rails as every section, so the logo, the `h1` and
every section edge line up. `x-cloud::guest-layout` has no other layout.

The header is the frame's first row: a fixed 64px bar (the height of the app's top bar) on the rails,
`bg-surface` with a `rail` hairline under it and no shadow. At the top of the page a `cross` marks
each point where a rail meets that hairline, from `xl`. Each cross is two halves: the bar's half is
clipped at the hairline and fades out once the page scrolls, and the spacer's half below it scrolls
away. A cross over scrolled content painted a `surface` square or a gray stub onto the hero panel
and the dark band, so the crosses only ever sit on the page's own surface. The bar holds the nav, the
GitHub and Discord counts from
`lg`, Sign In as a text link and Start for free as its one button, each on one line down to `md`.
On phones the menu opens as a full-width sheet over the bar.

The framed footer is quiet: the logo and blurb with four small social icons, four link columns,
then the copyright row with the theme switcher. No cells, no wordmark. The copyright names
Relaticle, Inc., as `.github/TRADEMARK.md` does, and the row carries the legal links and llms.txt.
`MarketingNavigation::legal()` holds them, and `closestTo()` reads it with the columns.

The old full-width header and footer are gone; the `framed` flag went with them on 2026-11-06. The
floating header card gave way to the bar on 2026-11-08: its shadow was the only one in the system,
and it sat 24px inside the rails, so two vertical edges ran side by side.

## Motion (`packages/Cloud/resources/js/motion.js`)

- Animate opacity, transform and clip-path only. Never a heading or body text.
- A reveal plays once, when it scrolls into view. Durations are 0.2s, 0.3s and 0.45s, with the
  ease `[0.22, 1, 0.36, 1]`. A sequence ends inside 5 seconds, or it needs a pause control (WCAG 2.2.2).
- A showcase demo plays once through `playOnEntry()`: it starts when the cell scrolls into view,
  holds its end state, resets when the cell leaves the viewport, and plays again on the next entry.
  It never repeats while the cell stays in view. The root carries `data-demo-state` (`idle`,
  `playing`, `done`), and `tests/Browser/Marketing/ShowcaseDemoTest.php` pins the states and each
  demo's end state in Chromium and WebKit. A demo observes its cell, not its root, when the root is
  wider than the cell.
- No demo draws a pointer cursor and none carries a pause, skip or replay control. That is a product
  decision of 2026-11-03, and each demo ends inside 5 seconds, so WCAG 2.2.2 asks for no control. The
  only stop is `prefers-reduced-motion`. A control comes back only with that decision reversed.
- A sequence awaits each `animate()` through the `step` it receives. A raw `await animate()` outlives
  a leave and commits its mid-flight value over the reset.
- `prefers-reduced-motion: reduce` skips the whole layer, demos included, and every element renders in
  its final state. The browser plugin cannot emulate it, so that pass is manual:
  `agent-browser set media light reduced-motion`.
- Never animate an element out of `display: none`. Stack the two states in one grid cell and toggle
  `invisible` (WebKit skips or flashes the first frame otherwise).
- An element whose classes Alpine sets renders its starting classes from the server, and the binding
  uses object syntax (`:class="{ '...': on, '...': ! on }"`) so Alpine can also remove them. A
  string `:class` never removes a server class. A bare `border` paints in `currentColor` until a colour
  class lands, which is how the homepage tabs flashed dark borders on every load.
  `PublicPagesTest` "renders the hero tabs in their first state before any script runs" pins them.

## Copy

Every claim names something the product does today; check it against the help docs before writing
it. Section headings carry the argument, because visitors scan headings.
