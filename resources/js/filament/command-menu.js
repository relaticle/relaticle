// The search and quick actions window. Commands filter here; records and side panels come from the CommandMenu component.
;(() => {
    const SEARCH_DELAY = 200
    const PREVIEW_DELAY = 100

    const normalize = (text) =>
        String(text ?? '')
            .normalize('NFD')
            .replace(/\p{Diacritic}/gu, '')
            .toLowerCase()

    const commandMenu = (config) => ({
        messages: config.messages,
        commands: config.commands.map((command) => ({ ...command, key: command.id, name: command.label })),
        isOpen: false,
        mode: 'search',
        query: '',
        records: [],
        meetings: [],
        isPending: false,
        failed: false,
        highlighted: null,
        preview: '',
        previews: {},
        request: 0,
        searchTimer: null,
        previewTimer: null,

        init() {
            for (const action of ['records', 'meetings', 'preview']) {
                // The window reports its own failures, so Livewire's error page and reload question stay away.
                this.$wire.$interceptRequest(action, ({ onError }) => onError(({ preventDefault }) => preventDefault()))
            }

            this.$watch('activeKey', () => this.loadPreview())
        },

        destroy() {
            clearTimeout(this.searchTimer)
            clearTimeout(this.previewTimer)
        },

        get text() {
            return this.query.trim()
        },

        get searchesRecords() {
            return this.mode === 'search' || this.text !== ''
        },

        get quickRows() {
            const upcoming = this.meetings.filter((meeting) => !meeting.isPast)
            const recent = this.meetings.filter((meeting) => meeting.isPast)
            const inGroup = (group) => (meeting) => ({ ...meeting, group })

            return this.commands.flatMap((command) =>
                command.id === 'meetings'
                    ? [
                          ...upcoming.map(inGroup(this.messages.upcomingMeetings)),
                          command,
                          ...recent.map(inGroup(this.messages.recentMeetings)),
                      ]
                    : [command],
            )
        },

        get groups() {
            const groups = new Map()
            const add = (name, row) => groups.set(name, [...(groups.get(name) ?? []), row])

            if (this.mode === 'actions') {
                const words = normalize(this.text).split(/\s+/)

                this.quickRows
                    .filter((row) => words.every((word) => normalize(`${row.name} ${row.group}`).includes(word)))
                    .forEach((row) => add(row.group, row))
            }

            this.records.forEach((row) => add(this.recordsHeading, row))

            return [...groups].map(([name, rows]) => ({ name, rows }))
        },

        get recordsHeading() {
            if (this.mode === 'actions') {
                return this.messages.records
            }

            return this.text === '' ? this.messages.recent : this.messages.results
        },

        // Until the answer for the new text arrives, Enter must not open a record of the old one.
        get rows() {
            const rows = this.groups.flatMap((group) => group.rows)

            return this.isPending ? rows.filter((row) => row.kind !== 'record') : rows
        },

        get active() {
            return this.isOpen ? (this.rows.find((row) => row.key === this.highlighted) ?? this.rows[0] ?? null) : null
        },

        get activeKey() {
            return this.active?.key ?? null
        },

        get hasPreview() {
            return this.active ? Boolean(this.active.kind) : this.records.length > 0
        },

        get isEmpty() {
            return !this.failed && this.groups.length === 0
        },

        get emptyText() {
            if (this.isPending) {
                return this.messages.searching
            }

            return this.text === '' ? '' : this.messages.none.replace(':query', () => this.text)
        },

        get announcement() {
            if (this.failed) {
                return this.messages.failed
            }

            if (this.isEmpty || this.isPending) {
                return this.emptyText
            }

            return this.rows.length === 1 ? this.messages.result : this.messages.count.replace(':count', this.rows.length)
        },

        rowId(row) {
            return `command-row-${row.key.replace(':', '-')}`
        },

        open(mode) {
            if (window.phoneScreen?.matches) {
                this.visit(config.searchUrl)

                return
            }

            this.mode = mode
            this.query = ''
            this.records = []
            this.previews = {}
            this.preview = ''
            this.isOpen = true
            this.onInput()

            if (mode === 'actions') {
                this.loadMeetings()
            }

            this.$nextTick(() => this.$refs.results.scrollTo({ top: 0 }))
        },

        close() {
            this.isOpen = false
            this.request++
            clearTimeout(this.searchTimer)
        },

        onInput() {
            this.request++
            this.highlighted = null
            this.failed = false
            this.isPending = this.searchesRecords
            clearTimeout(this.searchTimer)

            if (!this.searchesRecords) {
                this.records = []

                return
            }

            this.searchTimer = setTimeout(() => this.fetchRecords(), this.text === '' ? 0 : SEARCH_DELAY)
        },

        retry() {
            this.onInput()
            this.$refs.input.focus()
        },

        async fetchRecords() {
            const request = ++this.request

            try {
                const records = await this.$wire.records(this.text)

                if (request !== this.request) {
                    return
                }

                this.records = records
            } catch {
                if (request !== this.request) {
                    return
                }

                this.records = []
                this.failed = true
            }

            this.isPending = false
        },

        async loadMeetings() {
            this.meetings = await this.$wire.meetings().catch(() => this.meetings)
        },

        loadPreview() {
            const row = this.active

            clearTimeout(this.previewTimer)

            if (!row?.kind) {
                return
            }

            if (row.key in this.previews) {
                this.preview = this.previews[row.key]

                return
            }

            this.previewTimer = setTimeout(async () => {
                const html = await this.$wire.preview(row.type, row.id).catch(() => null)

                this.previews[row.key] = html ?? ''

                if (this.activeKey === row.key) {
                    this.preview = this.previews[row.key]
                }
            }, PREVIEW_DELAY)
        },

        highlight(row) {
            this.highlighted = row.key
        },

        move(step) {
            if (this.rows.length === 0) {
                return
            }

            const index = this.rows.findIndex((row) => row.key === this.activeKey)

            this.highlighted = this.rows[(index + step + this.rows.length) % this.rows.length].key
            this.$nextTick(() => document.getElementById(this.rowId(this.active))?.scrollIntoView({ block: 'nearest' }))
        },

        run(row, newTab = false) {
            if (row.kind === 'record') {
                this.visit(row.url, newTab)

                return
            }

            if (row.kind === 'meeting') {
                this.close()
                this.$wire.openMeeting(row.id)

                return
            }

            this[row.run.do](row.run, newTab)
        },

        visit(target, newTab = false) {
            const url = target?.url ?? target

            if (!url) {
                return
            }

            if (newTab || target.newTab) {
                window.open(url, '_blank', 'noopener')

                return
            }

            this.close()
            window.Livewire.navigate(url)
        },

        dispatch({ event }) {
            this.close()
            window.Livewire.dispatch(event)
        },

        search() {
            this.open('search')
        },

        form({ name }) {
            this.close()
            this.$wire.mountAction(name)
        },

        ask() {
            const url = new URL(config.askUrl, window.location.origin)

            if (this.text !== '') {
                url.searchParams.set('prompt', this.text)
            }

            this.visit(url.href)
        },

        async copyLink({ url }) {
            this.close()
            await navigator.clipboard.writeText(url)
            new window.FilamentNotification().title(this.messages.link_copied).success().send()
        },

        async favorite(run) {
            const isFavorite = !run.isFavorite

            this.close()
            await this.$wire.setFavorite(isFavorite)
            run.isFavorite = isFavorite
            this.commands.find((command) => command.id === 'favorite').name = isFavorite
                ? this.messages.removeFavorite
                : this.messages.addFavorite
        },

        onShortcut(event) {
            if (event.defaultPrevented || event.altKey) {
                return
            }

            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k' && !event.shiftKey) {
                if (!this.isOpen && this.isDialogOpen(event.target)) {
                    return
                }

                event.preventDefault()

                if (!this.isOpen || this.mode === 'search') {
                    this.open('actions')
                }

                return
            }

            if (this.isOpen || event.metaKey || event.ctrlKey || this.isBusy(event.target)) {
                return
            }

            if (event.key === '/') {
                event.preventDefault()
                this.open('search')
            }
        },

        isDialogOpen(target) {
            return Boolean(document.querySelector('.fi-modal-open') || target?.closest?.('[aria-modal=true], .fi-modal'))
        },

        // Bare keys stay off while someone types, or while a dialog, a menu or the chat panel has the page.
        isBusy(target) {
            const sidePanel = document.querySelector('[data-chat-side-panel]')

            return (
                this.isDialogOpen(target) ||
                Boolean(target?.isContentEditable) ||
                Boolean(target?.closest?.('input, textarea, select, [role=dialog], [role=menu], [role=listbox]')) ||
                Boolean(sidePanel && getComputedStyle(sidePanel).display !== 'none')
            )
        },

        onKeydown(event) {
            if (event.isComposing) {
                return
            }

            if (event.key === 'Escape') {
                event.preventDefault()
                event.stopPropagation()
                this.close()

                return
            }

            if (event.target !== this.$refs.input) {
                return
            }

            const keys = {
                ArrowDown: () => this.move(1),
                ArrowUp: () => this.move(-1),
                Enter: () => this.active && this.run(this.active, event.metaKey || event.ctrlKey),
                ...(event.shiftKey ? {} : { Tab: () => this.ask() }),
            }

            if (event.key in keys) {
                event.preventDefault()
                event.stopPropagation()
                keys[event.key]()
            }
        },
    })

    const register = () => window.Alpine.data('commandMenu', commandMenu)

    if (window.Alpine) {
        register()
    } else {
        document.addEventListener('alpine:init', register)
    }
})()
