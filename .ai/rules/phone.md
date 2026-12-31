---
paths:
  - 'app/Filament/**'
  - 'app/Livewire/**'
  - 'app/Enums/PhoneTab.php'
  - 'resources/css/filament/app/**'
  - 'resources/js/components/**'
  - 'resources/js/filament/**'
  - 'resources/views/filament/**'
  - 'resources/views/livewire/**'
  - 'resources/views/vendor/filament/**'
  - 'packages/Chat/resources/**'
  - 'packages/CustomAttributes/resources/**'
  - 'packages/EmailIntegration/resources/**'
  - 'packages/ImportWizard/resources/**'
  - 'packages/Cloud/resources/css/filament/app/**'
  - 'packages/Cloud/resources/views/filament/**'
---

# The panel on phones and tablets

The app panel has a phone design of its own: tabs, two-line rows, bottom sheets and full-screen forms.
A new screen is finished when it works in that design too.

## Which screen gets what

- A phone is narrower than 40rem, or on its side: narrower than 64rem and shorter than 30rem. A tablet
  is 40rem to 64rem wide and keeps the menu drawer, the tables and the board columns
- CSS asks with `max-sm:` or `@media (width < 40rem)`. `phoneOnItsSide()` in `vite.config.js` adds the
  sideways phone to every such query, only in the stylesheets that `resources/css/filament/app/theme.css`
  or its Cloud twin imports. A phone rule in any other stylesheet misses a phone on its side
- JavaScript asks `window.phoneScreen.matches`. An inline script that runs before the panel's scripts
  writes the same query out, as `chat-conversation.blade.php` does. `tests/Arch/ConventionsTest.php`
  fails when one of the three copies differs, and when a panel script writes another phone query
- A touch tablet gets its 44px targets from `tablet.css`. A new kind of control joins its list
- A React control takes them from two names in `shadcn.css`: the `tablet:` variant makes it 44px, and
  `touch-target` keeps it small and grows its tap area. `Button` and the other parts in
  `resources/js/components/ui` have them already, so only a bare `<button>` writes one.
  `tests/Browser/CRM/ReactTabletTest.php` fails a smaller control on the pages it opens

## Where each part lives

| Part | Owner |
|---|---|
| The five tabs and the tab a page belongs to | `App\Enums\PhoneTab` |
| What the Records tab lists | `Records::destinations()` |
| The settings list | `AllSettings`, from the settings navigation, so a new settings page joins by itself |
| Title, Back and actions in the top bar | `topbar-page-heading.blade.php`, buttons with `fi-phone-bar-btn` |
| List rows, selecting, the tools sheet | `phone-lists.css`, `phone-lists.js`, `tables/phone-tools.blade.php` |
| Boards as a list of stages | `HasPhoneBoard`, `phone-board.css` |
| Record pages | `HasPhoneRecord`, `phone-record.css` |
| Forms and field pickers | `phone-forms.css`, `sheet-backdrop.js`, `phone-dates.js` |
| What a phone is, for scripts | `phone-screen.js` |
| Dragging a sheet or a dialog closed | `sheet-drag.js` |
| The on-screen keyboard | `phone-typing.js` |

Extend the owner. A second row style, sheet or top bar for one screen is the drift this table prevents,
and no test reads for it, so a reviewer does.

## Rules for a screen

- Nothing scrolls the page sideways at 320px. A long row of chips, tabs or tools scrolls inside itself
- A control a finger uses is 44px or more, and a form field is 48px. A small icon may keep its size and
  grow its tap area with an `after:absolute after:-inset-*` layer
- Text in an input is 16px (`text-base`) or more, because iOS zooms the page into a smaller one
- Every action has a visible control. Hover, right click and drag are extras on top of it, as Move on a
  board row is for dragging a card
- `tests/Browser/Panel/PhoneScreensTest.php` opens the main screens at 320px and fails a page that scrolls
  sideways, a small button in the top bar or the tab bar, and an input under 16px. A new main screen joins
  its list

## Sheets and pickers

- A Filament dropdown opens as a bottom sheet with a handle, a name and Close, with no code of yours. It
  takes the name from `data-sheet-title`, else from the button that opened it, so an icon button needs an
  `aria-label`
- A picker with its own panel carries `data-sheet="<the Alpine method that closes it>"`, and
  `data-sheet-search` and `data-sheet-list` on its search box and list. `sheet-backdrop.js` then adds the
  Back button, the drag and the tap outside
- `sheet-drag.js` runs on Livewire and React pages. Each kind of page tells it what lies under the finger
  with `window.sheetUnder`: `sheet-backdrop.js` for Livewire, `SheetBar.tsx` for React. A page without
  that function throws on the first touch
- What is fixed to the bottom of the screen reads `--keyboard-height` and `--visible-top`. A `100dvh` box
  does not shrink for the iOS keyboard, so without them the button hides behind it
- A field focuses itself on load only where `window.avoidsSearchFocus()` is false. On a phone the keyboard
  would cover the list the reader came for

## Checking it

- Look at 393x852 in WebKit and 320x568 in Chromium, light and dark. Look at 852x393 when the screen has a
  sheet or a fixed bar. Then look at 768 and 1440 to see that no phone control leaked out
- A desktop browser opens no on-screen keyboard. A change to `phone-typing.js` or to a fixed bar needs a
  real iPhone, or the pull request lists it as not checked
