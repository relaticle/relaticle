// The board on a phone. What is folded stays on this phone, so it never changes the board other people see.
document.addEventListener('alpine:init', () => {
    const KEY = 'phone-board-folds'

    const saved = () => {
        try {
            return JSON.parse(localStorage.getItem(KEY)) ?? {}
        } catch {
            return {}
        }
    }

    window.Alpine.data('phoneBoard', () => ({
        open: saved(),
        all: {},
        row: null,
        opener: null,
        moving: null,

        init() {
            if (window.phoneScreen.matches) {
                this.load(this.unloaded().filter((column) => this.open[column]))
            }
        },

        isOpen(key, startsFolded) {
            return this.open[key] ?? !startsFolded
        },

        unloaded() {
            return JSON.parse(this.$root.dataset.unloaded)
        },

        set(keys, isOpen) {
            this.open = { ...this.open, ...Object.fromEntries(keys.map((key) => [key, isOpen])) }

            try {
                localStorage.setItem(KEY, JSON.stringify(this.open))
            } catch {
                // Private browsing can refuse storage. The stage still folds until the page is left.
            }
        },

        load(columns) {
            const missing = columns.filter((column) => this.unloaded().includes(column))

            return missing.length ? this.$wire.openPhoneStages(missing) : null
        },

        toggle(key, wasOpen, columns) {
            this.set([key], !wasOpen)
            wasOpen || this.load(columns)
        },

        foldAll(folded) {
            this.set(
                [...this.$root.querySelectorAll('[data-phone-section]')].map((section) => section.dataset.phoneSection),
                !folded,
            )
            folded || this.load(this.unloaded())
        },

        showAll(key, columns) {
            this.all = { ...this.all, [key]: true }
            this.load(columns)
        },

        openRow(opener, row) {
            this.opener = opener
            // The tap that opened it is still travelling, and a tap outside a sheet closes it.
            setTimeout(() => (this.row = row))
        },

        close() {
            this.row = null
            this.$nextTick(() => this.opener?.isConnected && this.opener.focus())
        },

        act(action) {
            const recordKey = this.row.id

            this.close()

            return this.$wire.mountAction(action, {}, { recordKey })
        },

        move(to) {
            const recordKey = this.row.id

            this.close()
            this.moving = recordKey
            this.set([to], true)
            this.load([to])
            this.$wire.mountAction('moveTo', { to }, { recordKey }).finally(() => (this.moving = null))
        },
    }))
})
