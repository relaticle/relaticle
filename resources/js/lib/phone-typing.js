// The tab bar steps aside while the on-screen keyboard is up, and sheets and forms stay in the part it leaves visible.
// Focus alone does not prove a keyboard: a page may focus a field by itself, and iOS then keeps the keyboard closed.
// Only the visible area shrinking does.
const SMALLEST_KEYBOARD = 120
const viewport = window.visualViewport

const update = () => {
    const page = document.documentElement
    const visible = viewport.height * viewport.scale
    // What is fixed hangs in the taller window once the address bar has shrunk. A pinch makes `innerHeight` small instead.
    const height = Math.max(page.clientHeight, window.innerHeight)
    const isTyping = window.matchMedia('(pointer: coarse)').matches && height - visible > SMALLEST_KEYBOARD

    // A page zoomed by pinching is panned too, and only a keyboard's own pan moves what is fixed.
    const top = isTyping && viewport.scale === 1 ? viewport.offsetTop : 0

    const isStarting = isTyping && !page.hasAttribute('data-typing')

    page.toggleAttribute('data-typing', isTyping)
    page.style.setProperty('--visible-top', `${top}px`)
    page.style.setProperty('--keyboard-height', `${isTyping ? height - visible - top : 0}px`)

    if (isStarting && document.activeElement.closest('[role=dialog], .ei-reader, [data-composer-window]')) {
        const { focusNode } = getSelection()
        const line = document.activeElement.isContentEditable ? (focusNode.parentElement ?? focusNode) : document.activeElement

        // The form just got shorter, which can leave the line being typed under its button.
        requestAnimationFrame(() => line.scrollIntoView({ block: 'nearest' }))
    }
}

viewport?.addEventListener('resize', update)
viewport?.addEventListener('scroll', update)
