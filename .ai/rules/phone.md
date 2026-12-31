---
paths:
  - 'app/Enums/PhoneTab.php'
  - 'resources/css/react/**'
  - 'resources/css/shadcn.css'
  - 'resources/js/components/**'
  - 'resources/js/lib/**'
  - 'resources/js/pages/**'
  - 'packages/Chat/resources/**'
  - 'packages/EmailIntegration/resources/css/**'
  - 'packages/Cloud/resources/css/react/**'
  - 'packages/Cloud/resources/js/pages/**'
---

# The app on phones and tablets

The app has a phone design of its own: tabs, two-line rows, bottom sheets and full-screen forms.
A new screen is finished when it works in that design too.

## Which screen gets what

- A phone is narrower than 40rem, or on its side: narrower than 64rem and shorter than 30rem. A tablet
  is 40rem to 64rem wide and keeps the menu drawer, the tables and the board columns
- CSS asks with `max-sm:` or `@media (width < 40rem)`. `phoneOnItsSide()` in `vite.config.js` adds the
  sideways phone to every such query, only in the stylesheets that `resources/css/react/theme.css`
  or its Cloud twin imports. A phone rule in any other stylesheet misses a phone on its side
- JavaScript asks `isPhone()` or `useIsPhone()` from `resources/js/lib/screen.ts`, and a plain script
  `window.phoneScreen.matches`. `resources/js/lib/phone-screen.js` holds the query.
  `tests/Arch/ConventionsTest.php` fails when it differs from the one in `vite.config.js`, and when another
  script writes a phone query
- A touch tablet gets 44px targets from two names in `shadcn.css`: the `tablet:` variant makes a control
  44px, and `touch-target` keeps it small and grows its tap area. `Button` and the other parts in
  `resources/js/components/ui` have them already, so only a bare `<button>` writes one. The chat's own
  controls get theirs in `resources/css/react/tablet.css`. `tests/Browser/CRM/ReactTabletTest.php` fails a
  smaller control on the pages it opens

## Where each part lives

| Part | Owner |
|---|---|
| The five tabs and the tab a page belongs to | `App\Enums\PhoneTab`, drawn by `frame/BottomTabs.tsx` |
| What the Records tab lists | `RecordTypesViewModel` |
| The settings list | `AllSettingsViewModel`, from the `SettingsPage` enum, so a new settings page joins by itself |
| Title, Back and actions in the top bar | `PageHeading.tsx`, drawn into `frame/Topbar.tsx` |
| List rows, selecting, the tools sheet | `PhoneRow.tsx`, `table/PhoneTools.tsx`, `table/SelectingBar.tsx` |
| Boards as a list of stages | `board/PhoneBoard.tsx` |
| Forms | `form/FormSheet.tsx` |
| The top of a bottom sheet | `SheetBar.tsx` |
| Dragging a sheet or a dialog closed | `resources/js/lib/sheet-drag.js` |
| The on-screen keyboard | `resources/js/lib/phone-typing.js` |

A component without a folder in this table is in `resources/js/components`. Extend the owner. A second row
style, sheet or top bar for one screen is the drift this table prevents, and no test reads for it, so a
reviewer does.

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

- `Panel` and `IconMenu` open as a bottom sheet on a phone, with a handle, a name and Close, with no code of
  yours. The name is their `title` or `label`. `FormSheet` fills the screen, and `Dialog` stays a window in
  the middle
- A popover or menu with content of its own puts a `SheetBar` on top. `SheetBar` tells `sheet-drag.js` what
  a finger closes, through `window.sheetUnder`
- What is fixed to the bottom of the screen reads `--keyboard-height` and `--visible-top`. A `100dvh` box
  does not shrink for the iOS keyboard, so without them the button hides behind it
- A field focuses itself on load only where `avoidsSearchFocus()` is false. On a phone the keyboard
  would cover the list the reader came for

## Checking it

- Look at 393x852 in WebKit and 320x568 in Chromium, light and dark. Look at 852x393 when the screen has a
  sheet or a fixed bar. Then look at 768 and 1440 to see that no phone control leaked out
- A desktop browser opens no on-screen keyboard. A change to `phone-typing.js` or to a fixed bar needs a
  real iPhone, or the pull request lists it as not checked
