// On a phone a dropdown opens as a bottom sheet over a dimmed page. A tap on the dim only closes
// the sheet, as a native sheet does. WebKit sends no click after a cancelled touch, so it closes on pointerdown.
const isPhone = () => window.phoneScreen.matches

const openSheet = () => {
    // Must match the max-sm: breakpoint the sheet rules use in resources/css/filament/app/theme.css.
    if (!isPhone()) {
        return null
    }

    return [...document.querySelectorAll(".fi-dropdown-panel[x-ref='panel']:not(.fi-modal *), [data-sheet]")].findLast(
        (panel) => panel.checkVisibility() && !panel.closest('.fi-sidebar'),
    )
}

// data-sheet names the method that closes a field's own picker. Filament's select has none to call, only its button.
const closeSheet = (sheet) => {
    if (sheet.dataset.sheet !== 'select') {
        window.Alpine.$data(sheet)[sheet.dataset.sheet || 'close']()

        return
    }

    const button = sheet.parentElement.querySelector('.fi-select-input-btn')

    button.focus({ preventScroll: true })
    button.click()
}

const modalOf = (node) => (node._x_teleportBack ?? node).closest('.fi-modal')

let tappedBackdrop = false

document.addEventListener(
    'pointerdown',
    (event) => {
        const sheet = openSheet()

        const modal = event.target.closest('.fi-modal')

        tappedBackdrop = false

        // A modal or the menu of a value opened from the sheet sits above it, and its taps belong there.
        if (!sheet || sheet.contains(event.target) || event.target.closest('[data-value-menu-root]') || (modal && modal !== modalOf(sheet))) {
            return
        }

        event.preventDefault()
        event.stopPropagation()
        closeSheet(sheet)
        tappedBackdrop = true
    },
    true,
)

document.addEventListener(
    'click',
    (event) => {
        if (!tappedBackdrop) {
            return
        }

        tappedBackdrop = false
        event.preventDefault()
        event.stopPropagation()
    },
    true,
)

// Filament draws an action menu in PHP, with no place for the bar the other sheets have, so it is added as the menu opens.
document.addEventListener(
    'dropdown-opened',
    ({ target }) => {
        if (openSheet() === target && !target.querySelector('.fi-sheet-bar')) {
            target.prepend(document.getElementById('sheet-bar').content.cloneNode(true))
        }
    },
    true,
)

// A field's picker is drawn by its own component, so it gets its bar here: a way back to the form and the field's name.
const addPickerBar = (frames = 10) => {
    const sheet = openSheet()

    // Some pickers show a few frames after the tap.
    if (!sheet?.dataset.sheet) {
        frames > 0 && requestAnimationFrame(() => addPickerBar(frames - 1))

        return
    }

    if (sheet.querySelector(':scope > .fi-sheet-bar')) {
        return
    }

    const field = (sheet._x_teleportBack ?? sheet).closest('.fi-fo-field')
    const bar = document.getElementById('picker-bar').content.cloneNode(true)

    bar.querySelector('.fi-sheet-title').textContent =
        sheet.dataset.sheetTitle ||
        field?.querySelector('.fi-fo-field-label-content')?.firstChild.textContent.trim() ||
        sheet.ariaLabel ||
        modalOf(sheet)?.querySelector('.fi-modal-heading')?.textContent.trim()
    bar.querySelector('button').addEventListener('click', (event) => {
        event.stopPropagation()
        closeSheet(sheet)
    })
    sheet.prepend(bar)
}

document.addEventListener(
    'click',
    ({ target }) => {
        if (!isPhone() || !target.closest('.fi-fo-field, [data-picker], [data-sheet]')) {
            return
        }

        const select = target.closest('.fi-select-input-btn')?.closest('.fi-select-input-ctn:not([data-sheet] *, .fi-ta-filters *)')

        if (select) {
            select.querySelector('.fi-dropdown-panel').dataset.sheet = 'select'
        }

        requestAnimationFrame(() => addPickerBar())
    },
    true,
)

// A dialog somebody has typed in stays open, so a drag never throws away half-written text.
const edited = new WeakSet()

const markEdited = ({ target }) => {
    const modal = target.closest?.('.fi-modal')

    modal && edited.add(modal)
}

document.addEventListener('input', markEdited)
document.addEventListener('change', markEdited)
document.addEventListener(
    'click',
    (event) => event.target.closest(".fi-modal .fi-fo-field :is([role='option'], .fi-toggle, .fi-select-input-value-remove-btn)") && markEdited(event),
    true,
)
document.addEventListener('modal-closed', ({ target }) => edited.delete(target), true)

// Answers true straight away where nothing asks: on a wide screen.
window.confirmDiscard = () =>
    new Promise((resolve) => {
        const question = document.getElementById('discard-changes')

        if (!isPhone() || !question) {
            return resolve(true)
        }

        question.returnValue = ''
        question.addEventListener('close', () => resolve(question.returnValue === 'discard'), { once: true })
        question.showModal()
    })

// A tap that would close a form somebody has filled in asks first, then goes through if the answer is to discard.
document.addEventListener(
    'click',
    (event) => {
        const modal = event.target.closest('.fi-modal:has(> .fi-modal-window-ctn > form)')
        const closer = event.target.closest(".fi-modal-close-btn, .fi-modal-footer-actions [x-on\\:click='close()']")

        if (!isPhone() || !edited.has(modal) || !(closer || event.target.matches('.fi-modal-window-ctn.fi-clickable'))) {
            return
        }

        event.preventDefault()
        event.stopImmediatePropagation()
        window.confirmDiscard().then((discards) => {
            if (discards) {
                edited.delete(modal)
                modal.querySelector('.fi-modal-close-btn').click()
            }
        })
    },
    true,
)

window.sheetUnder = (target) => {
    const sheet = openSheet()

    if (sheet?.contains(target)) {
        return { sheet, close: () => closeSheet(sheet) }
    }

    const modal = target.closest('.fi-modal')

    if (modal) {
        const dialog = target.closest('.fi-modal-window')
        const closes = dialog?.querySelector('.fi-modal-close-btn') && !modal.matches('.fi-width-screen') && !edited.has(modal)

        return closes ? { sheet: dialog, close: () => dialog.querySelector('.fi-modal-close-btn').click() } : null
    }

    return null
}
