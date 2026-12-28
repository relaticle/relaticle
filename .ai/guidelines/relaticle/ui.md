# UI

## Verifying visual work

- For every new or changed UI, open the closest matching Relaticle screen first. Reuse its components and design tokens. Compare rendered margins, padding, gaps, alignment, type sizes and control heights. Keep related controls closer together than separate groups. Check that the current location and next action are clear.
- Click through every affected Blade view, Livewire component and Filament page with `agent-browser`. Check populated and empty states, long labels, and any loading, error, disabled, filtered and expanded states the change affects.
- Inspect screenshots in light and dark on desktop and phone, including 393 × 852 and 320 × 568. Check readability, contrast, wrapping, overlap and unintended sideways scrolling. Open menus and panels, then tap the actions they might cover. `tests/Browser/Sequences/InsightsTest.php` checks that a recipient stays reachable with Outcomes open.
- Repeat the flow by keyboard. Check accessible names, visible focus, tab order and where focus lands after closing a dialog or removing the last item.
- Fix every in-scope issue you reproduce. Repeat the same steps with the same data, viewport and theme. Inspect fresh screenshots and recheck other affected uses of shared components. Show the final result and flag any check you could not run. Passing tests alone do not verify the design.
- agent-browser and the Browser suite both drive Chromium. CI runs WebKit only
  for test files tagged `pest()->group('webkit')`, in the `Browser Tests (WebKit)`
  job of `.github/workflows/ci.yml`. That job runs on pushes to main and before a
  release deploy, never on a pull request, where a defect that only WebKit shows
  passes every gate. After the Chromium pass, run the browser tests for the surfaces
  you changed in WebKit: `php artisan test --compact <files> --browser safari`.
  Install the engine once per machine with `pnpm exec playwright install webkit`.
- When WebKit breaks a surface Chromium passes, tag the test file that covers it
  with `pest()->group('webkit')`, so CI keeps checking it in WebKit.
  `tests/Browser/CRM/RichEditorBrowserTest.php` is the example: a rich editor
  selection froze Safari while every Chromium test passed.
- An SVG that reaches the page as a string (`svg()->toHtml()` inside `@js`, a
  JavaScript template) carries its own size class:
  `svg('ri-claude-fill', 'size-full')`. With only a `viewBox`, Chromium stretches
  it to its flex slot and WebKit collapses it to 0x0.
  `tests/Browser/Chat/ModelPickerTest.php` fails under `--browser safari` when a
  model picker icon loses its size.
- A visual bug the reporter sees and agent-browser does not show is an engine
  difference until proven otherwise. Reproduce it in WebKit before changing
  code, then re-run that repro after the fix.

## Marketing & demo surfaces

- Mockups of the product (hero tabs, demos) mirror the real app UI 1:1.
  Screenshot the actual app first and match sidebar, spacing, and component
  placement. External sites (e.g. attio.com) are inspiration for concept only,
  never for visual specifics.
- Use design tokens from `resources/css/theme.css`; don't introduce ad-hoc pixel
  values or colors without a semantic token.
- Demo/example content (names, companies, conversations) must read like real CRM
  data for the buyer persona. No placeholder-looking values.

## Stylesheets

- Each Tailwind entry lists its sources with `@source`, and `app.css` turns automatic detection off with
  `source(none)`. Detection reads `.gitignore`, which the Docker build never sees, so the image once
  scanned all of `vendor/` and shipped different CSS from production.
- A class written in a directory no entry lists never reaches the CSS. Add the directory to the entry
  whose pages render it.
- The docs, help, marketing and blog pages load `packages/Cloud/resources/css/cloud.css`, which imports core `app.css` and
  lists Cloud's own `@source` directories. `documentation.css` only `@reference`s `cloud.css`, because the docs shell loads
  both. It emits no utilities.
- The Dockerfile frontend stage copies or mounts every `@source` path. `tests/Arch/ConventionsTest.php`
  fails a path that does not exist or that the stage cannot see.
- Cloud's own stylesheets are exempt from that stage check, because the image never builds them. No core stylesheet may
  name `packages/Cloud`, and `tests/Arch/ConventionsTest.php` fails one that does.
- With Cloud present, the app and sysadmin panels load `packages/Cloud/resources/css/filament/{app,admin}/theme.css` in place
  of the core themes. Each imports its core theme and adds Cloud's `@source` directories. A class added to a Cloud billing view
  or sysadmin page reaches CSS only through them, and `packages/Cloud/tests/Feature/AppPanelThemeTest.php` pins the swap.

## Phones and tablets

- The app panel has its own phone design: five tabs, two-line rows, bottom sheets and full-screen forms. A new or
  changed panel screen ships with it in the same pull request, never as a follow-up.
- Read `.ai/rules/phone.md` before you touch a panel screen. It names the owner of each part, the sizes, and how a
  picker becomes a sheet.
- `tests/Browser/Panel/PhoneScreensTest.php` opens the main screens at 320px and fails a page that scrolls sideways, a
  bar button under 44px, or an input under 16px, which iOS zooms into.
- A phone is one definition with three copies: `phoneOnItsSide()` in `vite.config.js`, `window.phoneScreen`, and the
  inline script of the chat page. `tests/Arch/ConventionsTest.php` fails when they differ.

## Menus

- Every menu in the panels draws from five tokens in `resources/css/theme.css`: `menu-row` (32px rows),
  `menu-icon` (16px icons), `menu-max` (the 28rem height cap), `menu` (10px panel corners) and `menu-item`
  (6px row corners). The stock Filament
  dropdown takes them in `resources/css/filament/app/theme.css`, and the filter bar, Views and View settings use them
  as `h-menu-row`, `size-menu-icon`, `rounded-menu` and `rounded-menu-item`.
- A custom menu uses those utilities and never a raw height, icon size or radius. A phone sheet keeps its taller rows.
  `tests/Browser/Panel/MenusTest.php` opens Views, View settings, the filter picker, Import / Export and a column menu,
  and fails when a row, an icon or a corner leaves the spec. A new menu joins its dataset.
- A menu stops at `menu-max` (28rem) or 16px above the window edge, whichever comes first, and only its list scrolls.
  A Filament dropdown gets the room from its `size` prop. The filter bar measures it on open into `--menu-room`.
  `tests/Browser/Panel/MenusLayoutTest.php` fails a menu that runs past the window at 320px tall.
- A menu marks its current item with `fi-menu-check`, a 16px check at the row's end, and never with a fill or a text
  color. A fill on a row means hover or keyboard focus. `MenusLayoutTest.php` fails a current row that is filled, recolored
  or missing its check in Views, the sort chooser and a column menu.

## Chat components

- The chat draws every control from one set in `resources/css/theme.css`, sized by the `chat-*` radius and spacing
  tokens: `chat-icon-button`, `chat-button` (with `chat-button-primary` and `chat-button-danger`), `chat-composer-button`,
  `chat-link`, `chat-line`, `chat-menu-row`, `chat-chip` and `chat-notice`. The anonymous Blade components in
  `packages/Chat/resources/views/components` wrap the common ones: `x-chat::icon-button`, `x-chat::button`, `x-chat::line`,
  `x-chat::chip` and `x-chat::notice`.
- The classes sit in `@layer components`, so a utility on the element still wins for one use. `chat-chip` stays unlayered
  because the reply renderers emit it as bare HTML, so a utility cannot resize it.
- A new chat control uses one of them, and a new kind of control is added to the set first.
  `tests/Arch/ConventionsTest.php` fails a `<button>` under `packages/Chat/resources/views/livewire` that carries no
  `chat-` or Filament `fi-` class.
- A record field draws from one row set wherever the chat shows it: `chat-field`, `chat-field-label`, `chat-field-value`,
  `chat-value-old`, `chat-value-arrow`, `chat-chip-old` for a replaced option, `chat-paragraph` for a text with
  blank lines, and `chat-steps` for the steps of a sequence. The pending card renders it in Blade
  (`_dock-field`, `_dock-value`) and receipts and record cards in Alpine (`_proposal-field`), so a change to one is made to
  the other. The arrow and the new value wrap as one group, never by a character count. No test reads for this, so a
  reviewer reads for a field row that leaves the set.
- Every bordered block in a reply or the dock (records table, record card, plan, feedback box) is a `chat-block`, and
  its top row is a `chat-block-header` holding a `chat-block-icon`, a `chat-block-title` and an optional
  `chat-block-meta`. Decision buttons sit in a `chat-block-footer`. User bubbles, the composer and the inline edit box
  round with `rounded-chat-bubble`. `tests/Arch/ConventionsTest.php` fails `rounded-chat-block` or `rounded-2xl` written
  in a chat view or script.
- A reply keeps one rhythm and one left edge. Turns sit `chat-turn` apart and the parts of one reply (tool caption,
  text, blocks, sources, receipts, actions) `chat-part` apart. Prose, captions, line icons and blocks start on the same
  x: `chat-line` bleeds its hover padding outward, and `chat-actions` pulls the first icon button onto the text edge.
  Small status text (the tools a turn ran, a receipt's head, the sources label) is a `chat-caption`. Menus draw on
  `chat-menu-panel` with `chat-menu-row` rows. No test reads for spacing or alignment, so a reviewer reads for a margin
  or `px-1` that moves a part off the edge.

## Scripts

- `vite.config.js` builds every script that imports a package. Never add a second bundler, a build script in `bin/`, or a
  committed `dist/` file: a committed bundle drifts from its source, and only an extra CI check catches it.
  `tests/Arch/ConventionsTest.php` fails a `dist/` directory under `resources/` and a `bin/` script that imports a bundler.
- A script with no imports that Filament loads through `FilamentAsset` stays unbuilt in `resources/js/filament/`, as
  `slash-menu.js` and `payload-guard.js` do. `php artisan filament:assets` publishes it to `public/js/app/`.
- A rich editor plugin that imports TipTap is a Vite input in `resources/js/filament/rich-content-plugins/`, and its
  `getTipTapJsExtensions()` returns `Vite::asset()` for it. Filament's docs build one with esbuild from `bin/`. Do not
  follow them here.
- The `filament-rich-editor-modules` plugin in `vite.config.js` resolves `@tiptap/core` and `@tiptap/pm/{state,model,view}`
  to `window.FilamentRichEditor.tiptap`, for those plugin files and the packages listed in `richEditorPackages`. The chat
  composer keeps its own TipTap. A second ProseMirror copy breaks the editor's `instanceof` checks.
- A TipTap package a plugin imports goes in `richEditorPackages`, which also keeps it out of Vite's dev pre-bundling. The
  build fails when a plugin imports an unlisted `@tiptap/` package or another ProseMirror module, when code outside the
  plugins imports a listed package, and when a plugin's chunk loses the default export Filament imports.

## Icons (Lucide)

- UI icons are Lucide through `mallardduck/blade-lucide-icons`: `lucide-<name>`, outline only. Take names from
  Lucide's current list. The package still ships pre-1.0 aliases with stale artwork, such as `check-circle` for
  `circle-check`.
- Every Lucide icon carries the `lucide` class from `config/blade-lucide-icons.php`, and `resources/css/theme.css`
  draws it at a 1.75 stroke. A raw `<svg>` that draws `IconPath` data sets `stroke-width="1.75"` itself.
- Filament's own icons map to Lucide in `App\Support\PanelIcons`, registered for every panel in
  `AppServiceProvider`. `tests/Feature/Filament/PanelIconsTest.php` fails when a panel draws Filament's default set.
- Brand logos (GitHub, Discord, Claude, OpenAI, Google) stay Remix Icon `fill`, because Lucide draws no brand logos.
- `App\Support\IconPath::for()` turns an icon into one `d` for chat chips and record glyphs. It throws on an SVG
  element it cannot convert.
