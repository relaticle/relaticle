// A phone's top bar opens menus that live in the page. Their own trigger is hidden there, so the focus goes back
// to the button that was tapped.
window.openPhoneSheet = (selector, opener) => {
    const dropdown = window.Alpine.$data(document.querySelector(selector))

    // The tap that opened it is still travelling, and the menu closes on any tap outside itself.
    setTimeout(() => {
        dropdown.open(opener)

        const stop = window.Alpine.watch(
            () => dropdown.isOpen,
            (isOpen) => {
                if (isOpen) {
                    return
                }

                stop()

                if (opener.isConnected && [document.body, null].includes(document.activeElement)) {
                    opener.focus()
                }
            },
        )
    })
}

// Rows open their record until somebody chooses to select. From then on a tap anywhere on a row ticks it.
const listPage = document.documentElement
const selectableTable = () => window.Alpine.$data(document.querySelector('.fi-ta:has(.fi-ta-selection-cell, .fi-bulk-bar)'))

window.phoneSelection = {
    start: () => listPage.toggleAttribute('data-selecting', true),
    selectPage: () => selectableTable().toggleSelectRecordsOnPage(),
    stop() {
        listPage.removeAttribute('data-selecting')
        selectableTable().deselectAllRecords()
    },
}

document.addEventListener('livewire:navigated', () => listPage.removeAttribute('data-selecting'))

document.addEventListener(
    'click',
    (event) => {
        const row = listPage.hasAttribute('data-selecting') && window.phoneScreen.matches ? event.target.closest('.fi-ta-row') : null
        const checkbox = row?.querySelector('.fi-ta-record-checkbox')

        if (!checkbox || event.target === checkbox) {
            return
        }

        event.preventDefault()
        event.stopPropagation()
        checkbox.click()
    },
    true,
)

// A record's details open as a sheet on a phone. Wider screens show them beside the record.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('phoneDetails', () => ({
        isOpen: false,
        hasValueMenu: false,
        opener: null,

        // The Escape or the tap that closes the menu of a value must not reach the sheet as well.
        valueMenuToggled(isOpen) {
            isOpen ? (this.hasValueMenu = true) : setTimeout(() => (this.hasValueMenu = false))
        },

        open(opener) {
            this.opener = opener
            // The tap that opened it is still travelling, and a tap outside a sheet closes it.
            setTimeout(() => (this.isOpen = true))
        },

        close() {
            this.isOpen = false
            this.$nextTick(() => this.opener?.isConnected && this.opener.focus())
        },
    }))
})

// An address on a record opens the composer, when a mailbox is connected to send from. Without one the button links to
// the mailbox settings, and the address stays a plain link.
document.addEventListener('click', (event) => {
    const address = window.phoneScreen.matches && event.target.closest('.fi-record-page a[href^="mailto:"]')

    if (!address || !document.querySelector('.fi-record-rail-quick-actions button:is([wire\\:click*="composer:open"], [data-composes])')) {
        return
    }

    event.preventDefault()
    window.dispatchEvent(new CustomEvent('phone-details-close'))
    window.Livewire.dispatch('composer:open', { payload: { to: [address.getAttribute('href').slice('mailto:'.length)] } })
})

// A record's tabs run past the edge of a phone, and stay under the top bar while a long tab scrolls by.
window.showOpenTab = () => {
    const tab = window.phoneScreen.matches && document.querySelector('.fi-record-page .fi-record-pane .fi-tabs-item.fi-active')

    if (!tab) {
        return
    }

    const tabs = tab.parentElement
    const position = String([...tabs.children].indexOf(tab))

    if (position === listPage.dataset.openTab) {
        return
    }

    const isFirst = !listPage.dataset.openTab
    const top = tabs.parentElement.getBoundingClientRect().top - document.querySelector('.fi-topbar').offsetHeight

    listPage.dataset.openTab = position
    tabs.scrollTo({ left: tab.offsetLeft - (tabs.offsetWidth - tab.offsetWidth) / 2, behavior: isFirst ? 'auto' : 'smooth' })

    if (!isFirst && top < 0) {
        window.scrollBy({ top })
    }
}

document.addEventListener('livewire:navigated', () => {
    delete listPage.dataset.openTab
    window.showOpenTab()
})
document.addEventListener('livewire:init', () => window.Livewire.hook('morphed', window.showOpenTab))
