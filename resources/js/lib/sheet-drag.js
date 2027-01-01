// A finger drags a sheet or a dialog down to close it. Each page tells what lies under the finger with
// window.sheetUnder: the sheet and how it closes, or null.
const FLICK_SPEED = 0.5
// A grip that drags a row, and a photo that is moved, carry touch-none.
const HOLDS_THE_FINGER = 'input, textarea, select, [contenteditable], .touch-none'
let drag = null

const dragTarget = (target) => (window.phoneScreen.matches && !target.closest(HOLDS_THE_FINGER) ? window.sheetUnder(target) : null)

const isScrolled = (node, sheet) => {
    for (; node && node !== sheet.parentElement; node = node.parentElement) {
        if (node.scrollTop > 0) {
            return true
        }
    }

    return false
}

document.addEventListener(
    'touchstart',
    (event) => {
        const found = event.touches.length === 1 ? dragTarget(event.target) : null

        drag =
            found && !isScrolled(event.target, found.sheet)
                ? { ...found, x: event.touches[0].clientX, y: event.touches[0].clientY, at: event.timeStamp, by: 0, active: false }
                : null
    },
    { passive: true },
)

document.addEventListener(
    'touchmove',
    (event) => {
        if (!drag) {
            return
        }

        const down = event.touches[0].clientY - drag.y

        if (!drag.active) {
            if (Math.abs(down) < 6 && Math.abs(event.touches[0].clientX - drag.x) < 6) {
                return
            }

            if (down <= Math.abs(event.touches[0].clientX - drag.x)) {
                drag = null

                return
            }

            drag.active = true
            drag.sheet.classList.add('sheet-dragging')
        }

        event.preventDefault()
        drag.by = Math.max(0, down)
        drag.sheet.style.translate = `0 ${drag.by}px`
    },
    { passive: false },
)

const release = (event) => {
    if (!drag?.active) {
        drag = null

        return
    }

    const { sheet, close, by, at } = drag
    const closes = event.type === 'touchend' && (by > sheet.offsetHeight / 3 || (by > 24 && by / (event.timeStamp - at) > FLICK_SPEED))

    drag = null
    sheet.classList.remove('sheet-dragging')

    if (!closes) {
        sheet.style.translate = ''

        return
    }

    close()
    sheet.style.translate = '0 100%'
    setTimeout(() => (sheet.style.translate = ''), 350)
}

document.addEventListener('touchend', release)
document.addEventListener('touchcancel', release)
