// The search and quick actions window. Commands filter here; records and side panels come from the CommandMenu component.
;(() => {
    const SEARCH_DELAY = 200
    const PREVIEW_DELAY = 100
    const SPINNER_DELAY = 150

    const normalize = (text) =>
        String(text ?? '')
            .normalize('NFD')
            .replace(/\p{Diacritic}/gu, '')
            .toLowerCase()

    const commandMenu = (config) => {
        // Taken once from the window itself: a clicked row leaves the page before its search starts, and `this.$wire` with it.
        let wire
        let opener = null
        let interceptors = []

        return {
            messages: config.messages,
            types: config.types,
            commands: config.commands.map((command) => ({ ...command, key: command.id, name: command.label })),
            isOpen: false,
            mode: 'search',
            page: null,
            step: null,
            newName: '',
            menuIndex: null,
            query: '',
            records: [],
            meetings: [],
            isPending: false,
            foundNothing: false,
            failed: false,
            isExpired: false,
            waitingEnter: null,
            highlighted: null,
            preview: '',
            previews: {},
            isPreviewSlow: false,
            request: 0,
            searchTimer: null,
            previewTimer: null,
            spinnerTimer: null,

            init() {
                wire = this.$wire

                // The window reports its own failures, so Livewire's error page and reload question stay away.
                interceptors = ['records', 'meetings', 'preview'].map((action) =>
                    wire.$interceptRequest(action, ({ onError }) => onError(({ preventDefault }) => preventDefault())),
                )

                this.$watch('previewKey', () => this.loadPreview())
            },

            destroy() {
                interceptors.forEach((release) => release())
                clearTimeout(this.searchTimer)
                clearTimeout(this.previewTimer)
                clearTimeout(this.spinnerTimer)
            },

            get text() {
                return this.query.trim()
            },

            get searchesRecords() {
                if (this.step !== null) {
                    return this.step === 'link'
                }

                return this.mode === 'search' || this.text !== ''
            },

            get prompt() {
                if (this.step !== null) {
                    return {
                        link: this.messages.choose_record,
                        create: this.messages.choose_type,
                        column: this.messages.choose_attribute,
                    }[this.step]
                }

                return this.mode === 'search' ? this.messages.search : this.messages.placeholder
            },

            get creates() {
                return this.commands.filter((command) => command.run.do === 'form')
            },

            // What can be run without a search. The typed text narrows it.
            get quickRows() {
                if (this.step === 'link') {
                    return [this.fixedRow('without-record', this.messages.create_note, this.messages.without_record, 'form', { name: 'createNote' })]
                }

                if (this.step === 'create') {
                    const group = this.messages.create_named.replace(':name', () => this.newName)

                    return this.creates.map((command) => ({ ...command, group, keys: [] }))
                }

                if (this.step === 'column') {
                    return this.columnRows
                }

                return this.mode === 'actions' ? this.commandRows : []
            },

            get columnRows() {
                const { icon, name: group } = this.commands.find(({ id }) => id === 'add-column')
                const rows = this.page.columns.map(({ attribute, text }) => ({
                    key: `column-${attribute}`,
                    group,
                    name: text,
                    icon,
                    run: { do: 'press', target: `[data-add-column-item][data-attribute="${CSS.escape(attribute)}"]` },
                }))

                if (this.page.createsAttributes) {
                    const press = { target: '[data-view-settings-create]' }

                    rows.push({ ...this.fixedRow('create-attribute', group, this.messages.create_attribute, 'press', press), isPinned: true })
                }

                return rows
            },

            get commandRows() {
                const upcoming = this.meetings.filter((meeting) => !meeting.isPast)
                const recent = this.meetings.filter((meeting) => meeting.isPast)
                const inGroup = (group) => (meeting) => ({ ...meeting, group })

                return this.offeredCommands.flatMap((command) =>
                    command.id === 'meetings'
                        ? [
                              ...upcoming.map(inGroup(this.messages.upcomingMeetings)),
                              command,
                              ...recent.map(inGroup(this.messages.recentMeetings)),
                          ]
                        : [command],
                )
            },

            // The rows of a list page come and go with its open view, its selection and its buttons.
            get offeredCommands() {
                if (!this.page) {
                    return this.commands.filter(({ scope }) => !scope)
                }

                const { label, viewName, selected, offers } = this.page

                return this.commands
                    .filter(({ id, scope }) => (scope ? offers[id] : id !== 'ask'))
                    .map((command) => ({
                        ...command,
                        group: { view: viewName, page: label }[command.scope] ?? command.group,
                        hint: command.id === 'send-email' ? this.messages.selected.replace(':count', selected) : undefined,
                    }))
            },

            get groups() {
                const groups = new Map()
                const add = (name, row) => groups.set(name, [...(groups.get(name) ?? []), row])

                const words = normalize(this.text).split(/\s+/)
                // Beside records a command matches only from the start of a word. A list page's heading names the page, not the command.
                const start = this.step === null ? ' ' : ''
                const matches = ({ name, group, scope }) => {
                    const text = normalize(scope ? name : `${name} ${group}`)
                    // Twice, so "mail" and "e-mail" both find "E-Mail".
                    const label = ` ${text} ${text.replace(/[^\p{L}\p{N}]+/gu, ' ')}`

                    return words.every((word) => label.includes(start + word))
                }

                this.quickRows
                    .filter((row) => row.isPinned || matches(row))
                    .forEach((row) => add(row.group, row))

                this.records.forEach((row) => add(this.recordsHeading, row))

                if (this.offersCreate) {
                    const name = this.messages.create_named.replace(':name', () => this.text)

                    add(this.records.length > 0 ? this.recordsHeading : '', this.fixedRow('create-new', '', name, 'goTo', { step: 'create' }))
                }

                return [...groups].map(([name, rows]) => ({ name, rows }))
            },

            get offersCreate() {
                return (
                    (this.mode === 'search' || this.records.length === 0) &&
                    this.step === null &&
                    this.text !== '' &&
                    !this.isPending &&
                    !this.failed &&
                    this.creates.length > 0
                )
            },

            get recordsHeading() {
                if (this.mode === 'actions' && this.step === null) {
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
                return this.rows.find((row) => row.key === this.highlighted) ?? this.rows[0] ?? null
            },

            get activeKey() {
                return this.active?.key ?? null
            },

            // The active row outlives closing, so nothing jumps while the window fades out.
            get previewKey() {
                return this.isOpen ? this.activeKey : null
            },

            get hasPreview() {
                return this.active ? Boolean(this.active.kind) : this.records.length > 0
            },

            get isEmpty() {
                return !this.failed && this.groups.every((group) => group.rows.every((row) => row.key === 'create-new'))
            },

            get menuItems() {
                const row = this.active

                if (row?.kind !== 'record' || this.step !== null) {
                    return []
                }

                const items = [
                    { id: 'open', label: this.messages.open, run: () => this.visit(row.url) },
                    { id: 'new-tab', label: this.messages.new_tab, run: () => this.visit(row.url, true) },
                ]

                if (row.linkable && row.copy) {
                    const label = row.type === 'company' ? this.messages.copy_domain : this.messages.copy_email

                    items.push({ id: 'copy', label, run: () => this.copy(row.copy, this.messages.copied.replace(':value', () => row.copy)) })
                }

                if (row.linkable) {
                    this.creates
                        .filter((command) => command.run.takesRecord)
                        .forEach((command) => {
                            items.push({ id: command.id, label: command.name, run: () => this.mountForm(command.run.name, { type: row.type, id: row.id }) })
                        })
                }

                return items
            },

            get activeId() {
                if (this.menuIndex !== null) {
                    return `command-action-${this.menuIndex}`
                }

                return this.active ? this.rowId(this.active) : null
            },

            // Stays while the next answer loads, so it does not flicker with every letter.
            get showsNothingFound() {
                return this.isEmpty && this.text !== '' && (!this.isPending || this.foundNothing)
            },

            get emptyText() {
                if (this.isPending) {
                    return this.messages.searching
                }

                return this.text === '' ? '' : this.messages.none
            },

            get announcement() {
                if (this.failed) {
                    return this.isExpired ? this.messages.expired : this.messages.failed
                }

                if (this.isEmpty || this.isPending) {
                    return this.emptyText
                }

                return this.rows.length === 1 ? this.messages.result : this.messages.count.replace(':count', this.rows.length)
            },

            // Not `row`: the list's x-for uses that name, and it would win over this method.
            fixedRow(key, group, name, action, run) {
                return { key, group, name, icon: config.icons[key], run: { do: action, ...run } }
            },

            rowId(row) {
                return `command-row-${row.key.replace(':', '-')}`
            },

            readPage() {
                const view = document.querySelector('[data-page-label]')

                if (!view) {
                    return null
                }

                const massSend = document.querySelector('[data-mass-send]')
                const selected = massSend ? window.Alpine.$data(massSend).getSelectedRecordsCount() : 0
                const columns = [...document.querySelectorAll('[data-add-column-item]')].map(({ dataset }) => ({ ...dataset }))
                const createsAttributes = Boolean(document.querySelector('[data-add-column]') && document.querySelector('[data-view-settings-create]'))

                return {
                    label: view.dataset.pageLabel,
                    viewName: view.dataset.activeView,
                    selected,
                    columns,
                    createsAttributes,
                    offers: {
                        'favorite-view': Boolean(view.dataset.viewId),
                        'ask-view': true,
                        'send-email': selected > 0,
                        'create-view': document.querySelector('[data-create-view]') !== null,
                        'add-column': columns.length > 0 || createsAttributes,
                    },
                }
            },

            open(mode) {
                if (window.phoneScreen?.matches) {
                    this.visit(config.searchUrl)

                    return
                }

                if (!this.isOpen) {
                    opener = document.activeElement
                }

                this.mode = mode
                this.page = this.readPage()
                this.showFavorite('favorite-view', document.querySelector('[data-view-id]')?.dataset.viewFavorite === 'true')
                this.step = null
                this.query = ''
                this.records = []
                this.foundNothing = false
                this.previews = {}
                this.preview = ''
                this.isOpen = true
                this.onInput()

                if (mode === 'actions') {
                    this.loadMeetings()
                }

                this.$nextTick(() => {
                    this.$refs.results.scrollTo({ top: 0 })
                    this.$refs.input.focus()
                })
            },

            goTo({ step }) {
                if (!this.isOpen) {
                    this.open('actions')
                }

                this.newName = this.text
                this.step = step
                this.query = ''
                this.onInput()
                this.$refs.input.focus()
            },

            back() {
                if (this.menuIndex !== null) {
                    this.menuIndex = null

                    return
                }

                if (this.step === null) {
                    this.close()

                    return
                }

                this.query = this.step === 'create' ? this.newName : ''
                this.step = null
                this.onInput()
                this.$refs.input.focus()
            },

            toggleMenu() {
                this.menuIndex = this.menuIndex === null && this.menuItems.length > 0 ? 0 : null
                this.$refs.input.focus()
            },

            close() {
                this.isOpen = false
                this.menuIndex = null
                this.$refs.input.blur()
                opener?.focus({ preventScroll: true })
                this.request++
                clearTimeout(this.searchTimer)
            },

            onInput() {
                this.request++
                this.highlighted = null
                this.menuIndex = null
                this.failed = false
                this.isExpired = false
                this.waitingEnter = null
                this.isPending = this.searchesRecords
                clearTimeout(this.searchTimer)

                if (!this.searchesRecords) {
                    this.records = []

                    return
                }

                this.searchTimer = setTimeout(() => this.fetchRecords(), this.text === '' ? 0 : SEARCH_DELAY)
            },

            retry() {
                if (this.isExpired) {
                    window.location.reload()

                    return
                }

                this.onInput()
                this.$refs.input.focus()
            },

            async fetchRecords() {
                const request = ++this.request

                try {
                    const records = await wire.records(this.text, this.step === 'link')

                    if (request !== this.request) {
                        return
                    }

                    this.records = records
                    this.foundNothing = this.text !== '' && records.length === 0
                } catch (error) {
                    if (request !== this.request) {
                        return
                    }

                    this.records = []
                    this.foundNothing = false
                    this.failed = true
                    this.isExpired = error?.status === 419
                }

                this.isPending = false

                if (this.waitingEnter && this.records.length > 0) {
                    this.run(this.records[0], this.waitingEnter.newTab)
                }
            },

            async loadMeetings() {
                this.meetings = await wire.meetings().catch(() => this.meetings)
            },

            loadPreview() {
                const row = this.isOpen ? this.active : null

                clearTimeout(this.previewTimer)
                this.stopSpinner()

                if (!row?.kind) {
                    return
                }

                if (row.key in this.previews) {
                    this.preview = this.previews[row.key]

                    return
                }

                // A quick answer replaces the panel directly, so the spinner does not flash on every row.
                this.spinnerTimer = setTimeout(() => (this.isPreviewSlow = true), SPINNER_DELAY)

                this.previewTimer = setTimeout(async () => {
                    let html = ''

                    try {
                        html = (await wire.preview(row.type, row.id)) ?? ''
                        this.previews[row.key] = html
                    } catch {
                        // Not kept, so the next visit to the row asks again.
                    }

                    if (this.previewKey === row.key) {
                        this.preview = html
                        this.stopSpinner()
                    }
                }, PREVIEW_DELAY)
            },

            stopSpinner() {
                clearTimeout(this.spinnerTimer)
                this.isPreviewSlow = false
            },

            // The first click shows a row's side panel and the next one opens it. Below 48rem the panel is hidden.
            pick(row, newTab) {
                const showsPreview = row.kind && window.matchMedia('(min-width: 48rem)').matches

                if (newTab || !showsPreview || row.key === this.activeKey) {
                    this.run(row, newTab)

                    return
                }

                this.menuIndex = null
                this.highlighted = row.key
                this.$refs.input.focus()
            },

            move(step) {
                if (this.menuIndex !== null) {
                    this.menuIndex = (this.menuIndex + step + this.menuItems.length) % this.menuItems.length

                    return
                }

                if (this.rows.length === 0) {
                    return
                }

                const index = this.rows.findIndex((row) => row.key === this.activeKey)

                this.highlighted = this.rows[(index + step + this.rows.length) % this.rows.length].key
                this.$nextTick(() => document.getElementById(this.rowId(this.active))?.scrollIntoView({ block: 'nearest' }))
            },

            choose(newTab) {
                if (this.menuIndex !== null) {
                    this.menuItems[this.menuIndex].run()
                } else if (this.active) {
                    this.run(this.active, newTab)
                } else if (this.isPending) {
                    this.waitingEnter = { newTab }
                }
            },

            run(row, newTab = false) {
                if (row.kind === 'record' && this.step === 'link') {
                    this.mountForm('createNote', { type: row.type, id: row.id })

                    return
                }

                if (row.kind === 'record') {
                    this.visit(row.url, newTab)

                    return
                }

                if (row.kind === 'meeting') {
                    this.close()
                    wire.openMeeting(row.id)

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

                if (!this.showSection(url)) {
                    window.Livewire.navigate(url)
                }
            },

            // A link to a part of the open page would only reload it, so the part is shown and flashed instead.
            showSection(url) {
                const { pathname, hash } = new URL(url, window.location.origin)
                const section = hash && pathname === window.location.pathname ? document.querySelector(hash) : null

                section?.scrollIntoView({ block: 'nearest' })
                section?.animate(
                    [{ outline: '2px solid var(--primary-500)', outlineOffset: '8px' }, { outline: '2px solid transparent', outlineOffset: '8px' }],
                    { duration: 1200, easing: 'ease-in' },
                )

                return section !== null
            },

            dispatch({ event }) {
                this.close()
                window.Livewire.dispatch(event)
            },

            search() {
                this.open('search')
            },

            // The page's own button keeps the page's rules: what it may do, and what it does next.
            press({ target }) {
                this.close()
                setTimeout(() => document.querySelector(target)?.click())
            },

            form({ name, takesRecord, asksForRecord }) {
                const type = wire.pageRecordType
                const page = type && takesRecord ? { type, id: wire.pageRecordId } : {}

                if (asksForRecord && !type && this.step === null) {
                    this.goTo({ step: 'link' })

                    return
                }

                this.mountForm(name, { ...page, ...(this.step === 'create' ? { name: this.newName } : {}) })
            },

            mountForm(name, args) {
                this.close()
                wire.mountAction(name, args)
            },

            ask() {
                const url = new URL(config.askUrl, window.location.origin)

                if (this.text !== '') {
                    url.searchParams.set('prompt', this.text)
                }

                this.visit(url.href)
            },

            copyLink({ url }) {
                this.copy(url, this.messages.url_copied)
            },

            async copy(text, message) {
                this.close()
                await navigator.clipboard.writeText(text)
                new window.FilamentNotification().title(message).success().send()
            },

            favorite({ isFavorite }) {
                this.close()
                wire.setFavorite(!isFavorite, this.openViewId())
            },

            openViewId() {
                return document.querySelector('[data-view-id]')?.dataset.viewId || null
            },

            showFavorite(id, isFavorite) {
                const command = this.commands.find((command) => command.id === id)

                command.run.isFavorite = isFavorite
                command.name = isFavorite ? this.messages.removeFavorite : this.messages.addFavorite
            },

            // The page, the sidebar and this window can all change the favorite, so its state is read back after each change.
            async syncFavorite() {
                const viewId = this.openViewId()

                if (viewId) {
                    const isFavorite = await wire.isFavorite(viewId)

                    document.querySelector(`[data-view-id="${viewId}"]`)?.setAttribute('data-view-favorite', isFavorite)
                    this.showFavorite('favorite-view', isFavorite)
                } else if (this.commands.some(({ id }) => id === 'favorite')) {
                    this.showFavorite('favorite', await wire.isFavorite())
                }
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

                    if (!this.isOpen) {
                        this.open('actions')
                    } else if (this.menuIndex !== null || this.menuItems.length > 0) {
                        this.toggleMenu()
                    } else if (this.mode === 'search' && this.step === null) {
                        this.open('actions')
                    }

                    return
                }

                // A click on the side panel or a heading leaves the focus on the page, outside the window.
                if (this.isOpen && event.target === document.body) {
                    this.onKeydown(event)
                }

                if (this.isOpen || event.metaKey || event.ctrlKey || this.isBusy(event.target)) {
                    return
                }

                if (event.key === '/') {
                    event.preventDefault()
                    this.open('search')

                    return
                }

                const command = this.creates.find(({ keys }) => keys.includes(event.key.toUpperCase()))

                if (command && !event.shiftKey && !window.phoneScreen?.matches) {
                    event.preventDefault()
                    this.form(command.run)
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
                    [...document.querySelectorAll('.fi-dropdown-panel, [role=menu]')].some((menu) => menu.getClientRects().length > 0) ||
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
                    this.back()

                    return
                }

                if (event.target !== this.$refs.input) {
                    if (event.metaKey || event.ctrlKey || event.altKey || event.target.closest?.('button, a')) {
                        return
                    }

                    this.$refs.input.focus()
                }

                const keys = {
                    ArrowDown: () => this.move(1),
                    ArrowUp: () => this.move(-1),
                    Enter: () => this.choose(event.metaKey || event.ctrlKey),
                    ...(event.shiftKey || this.step !== null || this.menuIndex !== null ? {} : { Tab: () => this.ask() }),
                }

                if (event.key in keys) {
                    event.preventDefault()
                    event.stopPropagation()
                    keys[event.key]()
                }
            },
        }
    }

    const register = () => window.Alpine.data('commandMenu', commandMenu)

    if (window.Alpine) {
        register()
    } else {
        document.addEventListener('alpine:init', register)
    }
})()
