// Each header rendered by ResizableColumns::apply() runs one `resizableColumn` instance,
// which owns its drag handle.

(() => {
    let dragGuideline = null

    // The guideline lives inside the scroll wrapper, so a horizontal scroll mid-drag keeps it on
    // the column edge.
    function ensureDragGuideline(wrapper) {
        if (!dragGuideline) {
            dragGuideline = document.createElement('div')
            dragGuideline.className = 'column-resize-guideline'
        }
        if (dragGuideline.parentElement !== wrapper) {
            wrapper.appendChild(dragGuideline)
        }
        return dragGuideline
    }

    function moveDragOverlay(wrapper, contentX, height) {
        Object.assign(ensureDragGuideline(wrapper).style, { display: 'block', left: `${contentX}px`, height: `${height}px` })
    }

    function hideDragOverlay() {
        if (dragGuideline) dragGuideline.style.display = 'none'
    }

    function stepFocus(items, delta) {
        const index = items.indexOf(document.activeElement)

        items[(index + delta + items.length) % items.length]?.focus()
    }

    // The same phone the panel's `max-sm` rules know: a narrow screen, or a phone on its side (vite.config.js).
    window.phoneScreen = window.matchMedia('(width < 40rem), (width < 64rem) and (height < 30rem)')

    // On a touch screen or a narrow window a focused search box zooms the page and the keyboard covers the menu.
    window.avoidsSearchFocus = () => window.phoneScreen.matches || window.matchMedia('(pointer: coarse)').matches

    // The add panel of View settings, for the table's list and the board's card attributes.
    window.viewSettingsAddPanel = ({ root, items, key, back, pick, search = '[data-view-settings-search]', create = '[data-view-settings-create]' }) => ({
        query: '',
        pending: [],
        revision: 0,

        matches(text) {
            return text.toLowerCase().includes(this.query.trim().toLowerCase())
        },

        isCandidate(item) {
            this.revision

            return !this.pending.includes(item.dataset[key]) && this.matches(item.dataset.text)
        },

        addItems() {
            return [...root(this).querySelectorAll(items)].filter((item) => this.isCandidate(item))
        },

        stepAdd(delta) {
            const scope = root(this)
            const rows = [...this.addItems(), ...scope.querySelectorAll(create)]

            if (rows.length === 0) return

            const index = rows.indexOf(document.activeElement)
            const next = index === -1 ? (delta > 0 ? 0 : rows.length - 1) : index + delta

            if (next < 0) {
                scope.querySelector(search).focus()
            } else {
                rows[Math.min(next, rows.length - 1)].focus()
            }
        },

        pickFirst() {
            if (this.pending.length > 0) return

            const first = this.addItems()[0]

            if (first) this[pick](first.dataset[key])
        },

        focusAddStart(scope = root(this)) {
            scope.querySelector(window.avoidsSearchFocus() ? back : search).focus()
        },
    })

    // `.fi-ta-content-ctn` scrolls horizontally, which defeats `position: sticky` on the header,
    // and a scroll listener lags the compositor. A scroll-driven animation pins it instead.
    const stickyHeadersSupported =
        typeof CSS !== 'undefined' && CSS.supports('animation-timeline', 'scroll()')

    let stickyHeadersWired = false
    let stickyHeadersStyleElement = null

    const PAGE_SCROLL_TIMELINE = '--resizable-page-scroll'

    // The panel scrolls inside `.fi-layout` (html and body are overflow hidden), not the document.
    function pageScroller(table) {
        let node = table.closest('.fi-ta-content-ctn')?.parentElement
        while (node && node !== document.body) {
            if (/auto|scroll/.test(getComputedStyle(node).overflowY)) return node
            node = node.parentElement
        }

        return null
    }

    function pinLine(scrollerTop) {
        const topbar = document.querySelector('.fi-topbar-ctn')
        const topbarBottom = topbar && ['sticky', 'fixed'].includes(getComputedStyle(topbar).position)
            ? topbar.getBoundingClientRect().bottom
            : 0

        return Math.max(scrollerTop, topbarBottom)
    }

    function stickyHeaderStyleElement() {
        if (!stickyHeadersStyleElement) {
            stickyHeadersStyleElement = document.createElement('style')
            stickyHeadersStyleElement.id = 'resizable-sticky-headers'
            document.head.appendChild(stickyHeadersStyleElement)
        }

        return stickyHeadersStyleElement
    }

    function showsCards(table) {
        return window.phoneScreen.matches && table.classList.contains('fi-ta-table-stacked-on-mobile')
    }

    // Keyframes cannot interpolate CSS variables, so each table's pixel range is written out.
    function measureStickyHeaders() {
        if (!stickyHeadersSupported) return

        let css = ''

        document.querySelectorAll('table.fi-ta-resizable-table > thead').forEach((thead, index) => {
            const table = thead.parentElement
            const maxShift = Math.max(0, table.offsetHeight - thead.offsetHeight)

            if (maxShift === 0 || showsCards(table)) {
                thead.removeAttribute('data-sticky-header')

                return
            }

            const scroller = pageScroller(table)
            const scrollerTop = scroller ? scroller.getBoundingClientRect().top : 0
            const scrollTop = scroller ? scroller.scrollTop : window.scrollY
            const tableTop = table.getBoundingClientRect().top - scrollerTop + scrollTop
            const start = Math.max(0, tableTop - (pinLine(scrollerTop) - scrollerTop))

            if (scroller) {
                scroller.style.scrollTimeline = `${PAGE_SCROLL_TIMELINE} block`
            }

            thead.dataset.stickyHeader = String(index)
            css +=
                `@keyframes pin-header-${index}{from{transform:translateY(0)}to{transform:translateY(${maxShift}px)}}` +
                `[data-sticky-header="${index}"]{` +
                'will-change:transform;' +
                `animation:pin-header-${index} linear both;` +
                `animation-timeline:${scroller ? PAGE_SCROLL_TIMELINE : 'scroll(root block)'};` +
                `animation-range:${start}px ${start + maxShift}px}`
        })

        const style = stickyHeaderStyleElement()
        if (style.textContent !== css) style.textContent = css
    }

    let stickyRecalcPending = false

    function scheduleStickyRecalc() {
        if (!stickyHeadersSupported) return
        if (stickyRecalcPending) return

        stickyRecalcPending = true
        requestAnimationFrame(() => {
            stickyRecalcPending = false
            measureStickyHeaders()
        })
    }

    function wireStickyHeaders() {
        if (stickyHeadersWired) return
        stickyHeadersWired = true

        if (!stickyHeadersSupported) return

        window.addEventListener('resize', scheduleStickyRecalc, { passive: true })
        document.addEventListener('livewire:navigated', scheduleStickyRecalc)

        measureStickyHeaders()
    }

    // The actions column's header carries the Add column menu when the page offers one, and Filament then drops its class.
    const ACTIONS_HEADER = '.fi-ta-actions-header-cell, th:has(> .fi-ta-add-column)'

    // Every data column carries an exact width. Under `table-layout: fixed` the actions column,
    // which has only a floor, takes whatever space is left so the table still fills its wrapper.
    function computeMinTableWidth(table) {
        let total = 0
        table.querySelectorAll('thead th').forEach((th) => {
            const saved = th.dataset.resizableWidth
            if (saved) { total += parseInt(saved, 10); return }
            if (th.matches(`.fi-ta-selection-cell, ${ACTIONS_HEADER}`)) { total += parseFloat(getComputedStyle(th).minWidth); return }
            total += Math.round(th.offsetWidth)
        })
        return total
    }

    function applyTableSizing(table) {
        if (showsCards(table)) {
            table.style.tableLayout = ''
            table.style.width = ''
            return
        }

        table.style.tableLayout = 'fixed'

        const wrapper = table.closest('.fi-ta-content-ctn')
        const wrapperWidth = wrapper?.clientWidth ?? 0
        const columnsWidth = computeMinTableWidth(table)

        table.style.width = columnsWidth > wrapperWidth ? `${columnsWidth}px` : '100%'
    }

    const widthRecalcPending = new WeakSet()
    const observedWrappers = new WeakSet()

    function scheduleSizingUpdate(table) {
        if (widthRecalcPending.has(table)) return
        widthRecalcPending.add(table)
        requestAnimationFrame(() => {
            widthRecalcPending.delete(table)
            if (table.isConnected) {
                applyTableSizing(table)
                applyPinnedOffsets(table)
                scheduleStickyRecalc()
            }
        })
    }

    // Observing the wrappers catches sidebar collapses and window resizes without watching rows.
    const wrapperResizeObserver = typeof ResizeObserver === 'undefined'
        ? null
        : new ResizeObserver((entries) => {
            entries.forEach((entry) => {
                const table = entry.target.querySelector('table.fi-ta-resizable-table')
                if (table) scheduleSizingUpdate(table)
            })
        })

    // A Livewire morph resets the wrapper's horizontal scroll to 0. The position is kept off the
    // DOM, which the morph would strip, so a sort or search does not jump back to the left edge.
    const wrapperScrollLeft = new WeakMap()
    const scrollTrackedWrappers = new WeakSet()

    function trackWrapperScroll(wrapper) {
        if (scrollTrackedWrappers.has(wrapper)) return
        scrollTrackedWrappers.add(wrapper)
        wrapper.addEventListener('scroll', () => {
            wrapperScrollLeft.set(wrapper, wrapper.scrollLeft)
            markScrolledSideways(wrapper.querySelector('table.fi-ta-table'))
        }, { passive: true })
    }

    function markScrolledSideways(table) {
        table?.toggleAttribute('data-scrolled-x', (table.closest('.fi-ta-content-ctn')?.scrollLeft ?? 0) > 0)
    }

    // Each pinned cell sticks at the selection column's width plus the pinned widths before it.
    function applyPinnedOffsets(table) {
        const pinned = headersOf(table).filter((th) => th.dataset.columnPinned === '1')
        const selection = table.querySelector('thead .fi-ta-selection-cell')
        let left = selection?.offsetWidth ?? 0
        const offsets = pinned.map((th) => {
            const offset = left
            left += parseInt(th.dataset.resizableWidth, 10) || th.offsetWidth
            return offset
        })
        // Pins stick only while the widest other column and the actions column still fit beside them, so none is cut off.
        const room = table.closest('.fi-ta-content-ctn')?.clientWidth || Infinity
        const actions = table.querySelector(`thead :is(${ACTIONS_HEADER})`)?.offsetWidth ?? 0
        const widest = Math.min(window.filamentData.defaultColumnWidth, Math.max(0, ...headersOf(table).filter((th) => !pinned.includes(th)).map((th) => parseInt(th.dataset.resizableWidth, 10) || th.offsetWidth)))
        const active = pinned.length > 0 && left + actions + widest <= room && !showsCards(table)

        table.classList.toggle('fi-ta-has-pinned', active)
        table.querySelectorAll('[data-column-pinned-last]').forEach((cell) => cell.removeAttribute('data-column-pinned-last'))
        pinned.forEach((th, index) => {
            [th, ...table.querySelectorAll(`.fi-ta-cell-${CSS.escape(th.dataset.resizableColumnId)}`)].forEach((cell) => {
                const left = active ? `${offsets[index]}px` : ''
                if (cell.style.left !== left) cell.style.left = left
                cell.toggleAttribute('data-column-pinned-last', active && index === pinned.length - 1)
            })
        })
        markScrolledSideways(table)
    }

    function lockTable(table) {
        if (table.dataset.resizableLayoutLocked === '1') return

        table.classList.add('fi-ta-resizable-table')
        applyTableSizing(table)

        const wrapper = table.closest('.fi-ta-content-ctn')
        if (wrapper) {
            trackWrapperScroll(wrapper)
            if (getComputedStyle(wrapper).position === 'static') {
                wrapper.style.position = 'relative'
            }
            if (wrapperResizeObserver && !observedWrappers.has(wrapper)) {
                observedWrappers.add(wrapper)
                wrapperResizeObserver.observe(wrapper)
            }
        }

        table.dataset.resizableLayoutLocked = '1'
        applyPinnedOffsets(table)
        scheduleStickyRecalc()
    }

    // A morph keeps the server-rendered widths but strips the table class, the lock flag, the
    // label wrappers and the handles, so a table its component morphed is rebuilt from its headers.
    function rebuildResizableTablesAfterMorph({ el }) {
        const selector = 'table.fi-ta-table:has(thead th[x-data^="resizableColumn"])'
        const tables = new Set(el.querySelectorAll?.(selector))
        const enclosing = el.closest?.(selector)
        if (enclosing) tables.add(enclosing)

        if (tables.size === 0) restoreLabelFocus(el)

        tables.forEach((table) => {
            delete table.dataset.resizableLayoutLocked
            lockTable(table)
            table.querySelectorAll('thead th[x-data^="resizableColumn"]').forEach(reapplyHeader)

            if (el.contains(table)) {
                restoreColumnFocus(table)
                restoreLabelFocus(table)
            }

            const wrapper = table.closest('.fi-ta-content-ctn')
            const savedScrollLeft = wrapper && wrapperScrollLeft.get(wrapper)
            if (wrapper && savedScrollLeft && wrapper.scrollLeft !== savedScrollLeft) {
                wrapper.scrollLeft = savedScrollLeft
            }
        })
    }

    // A block laid out at `max-content` takes the width its content asks for. All writes come before
    // any read, because a read between writes forces a full table layout per element.
    function naturalWidths(elements) {
        const saved = elements.map((element) => element && { width: element.style.width, maxWidth: element.style.maxWidth })
        elements.forEach((element) => element && Object.assign(element.style, { width: 'max-content', maxWidth: 'none' }))
        const widths = elements.map((element) => (element ? element.getBoundingClientRect().width : 0))
        elements.forEach((element, index) => element && Object.assign(element.style, saved[index]))

        return widths
    }

    // The cells are border-box, so the width a column is given must also cover its 1px divider.
    function horizontalInset(element) {
        const style = getComputedStyle(element)

        return ['paddingLeft', 'paddingRight', 'borderLeftWidth', 'borderRightWidth']
            .reduce((total, property) => total + parseFloat(style[property]), 0)
    }

    function wrapHeaderLabel(th) {
        if (th.querySelector(':scope > .fi-ta-resizable-label')) return

        const wrapper = document.createElement('span')
        wrapper.className = 'fi-ta-resizable-label'
        wrapper.append(...Array.from(th.childNodes).filter((node) => !node.matches?.('.column-resize-handle-bar')))
        th.insertBefore(wrapper, th.firstChild)
    }

    // Filament swallows a click on a sort button while the table loads, but a header click must still open the menu.
    function releaseSortButton(th) {
        th.querySelector('.fi-ta-header-cell-sort-btn')?.removeAttribute('data-prevent-disabled-clicks')
    }

    function reapplyHeader(th) {
        wrapHeaderLabel(th)
        releaseSortButton(th)
        if (!th.querySelector('.column-resize-handle-bar')) {
            window.Alpine?.$data?.(th)?.createHandle?.()
        }
        if (!headerTrigger(th)?.hasAttribute('data-column-menu-trigger')) {
            window.Alpine?.$data?.(th)?.createColumnControls?.()
        }
    }

    // A move re-renders the headers, so the control that started it is focused again afterwards.
    let pendingColumnFocus = null
    // The label modal's own focus return lands on the body once the morph that closes it redraws the header.
    let labelFocus = null

    document.addEventListener('x-modal-opened', () => {
        if (labelFocus) labelFocus.opened = true
    })

    window.addEventListener('arm-label-focus', ({ detail }) => {
        labelFocus = { target: () => document.querySelector(detail.selector), opened: false }
    })

    function restoreLabelFocus(table) {
        if (!labelFocus?.opened || document.querySelector('.fi-modal-open')) return
        labelFocus.target(table)?.focus({ preventScroll: true })
        labelFocus = null
    }

    function forgetColumnFocus() {
        pendingColumnFocus = null
    }

    function runColumnAction(run, focusColumn) {
        pendingColumnFocus = focusColumn
        Promise.resolve(run()).catch(forgetColumnFocus)
    }

    function restoreColumnFocus(table) {
        if (!pendingColumnFocus) return
        const handle = columnHandle(table, pendingColumnFocus)
        pendingColumnFocus = null
        handle?.focus()
    }

    // The sort control is already focusable, so it carries the menu; a column that cannot sort uses its label.
    function headerTrigger(th) {
        return th?.querySelector('.fi-ta-header-cell-sort-btn') ?? th?.querySelector(':scope > .fi-ta-resizable-label') ?? null
    }

    // A morph strips and rebuilds the header controls, so a trigger is found again by its column.
    function columnHandle(table, column) {
        return headerTrigger(headersOf(table).find((header) => headerName(header) === column))
    }

    function headersOf(table) {
        return [...table.querySelectorAll('thead th[x-data^="resizableColumn"]')]
    }

    // The filter bar owns the sort list, so the menu reads the copy the server last rendered there.
    function sortsOf(table) {
        const state = table?.querySelector('[data-filter-bar]')?.dataset.state

        return state ? JSON.parse(state).sorts.map(({ column, direction }) => ({ column, direction })) : []
    }

    function headerName(th) {
        return th ? window.Alpine?.$data?.(th)?.columnName ?? null : null
    }

    // The pinned columns stay put, so a column moves only among the unpinned ones.
    function isMovable(th) {
        return th !== undefined && th.dataset.columnPinned !== '1'
    }

    function moveTargets(th) {
        const headers = headersOf(th.closest('table'))
        const index = headers.indexOf(th)
        const left = headers[index - 1]
        const canSwapWith = (other) => isMovable(th) && isMovable(other)

        return {
            movable: isMovable(th),
            canMoveLeft: canSwapWith(left),
            canMoveRight: canSwapWith(headers[index + 1]),
            before: {
                left: left ? headerName(left) : null,
                right: headers[index + 2] ? headerName(headers[index + 2]) : null,
            },
            // Where focus goes when this column is hidden.
            neighbour: headerName(left ?? headers[index + 1]),
        }
    }

    // A header press only turns into a drag past this distance, so a click still opens the menu.
    const DRAG_THRESHOLD = 4
    // Within this distance of the scroll wrapper's edge, a drag scrolls the table sideways.
    const AUTO_SCROLL_EDGE = 48
    const AUTO_SCROLL_MAX_SPEED = 18

    // A copy of the real column follows the pointer: its header and every cell, each at its own height and
    // offset, so group rows keep their gaps. It ends where the table's visible area does.
    function createDragGhost(th, cells) {
        const top = th.getBoundingClientRect().top
        const visibleBottom = Math.min(window.innerHeight, th.closest('.fi-ta-content-ctn')?.getBoundingClientRect().bottom ?? window.innerHeight)
        const ghost = document.createElement('div')
        ghost.className = 'fi-ta-column-drag-ghost'
        // The copied cells carry Livewire and Alpine directives that must not start up again.
        ghost.setAttribute('x-ignore', '')
        // A copy for the eye only: screen readers and the keyboard skip it.
        ghost.inert = true
        const { font, color } = getComputedStyle(th.closest('table'))
        Object.assign(ghost.style, { width: `${th.offsetWidth}px`, height: `${Math.min(visibleBottom, (cells.at(-1) ?? th).getBoundingClientRect().bottom) - top}px`, font, color })
        ghost.append(...[...cells, th].map((cell) => copyColumnCell(cell, cell.getBoundingClientRect().top - top)))
        ghost.querySelectorAll('[id]').forEach((element) => element.removeAttribute('id'))
        document.body.appendChild(ghost)

        return ghost
    }

    function copyColumnCell(cell, top) {
        const copy = document.createElement('div')
        copy.className = `${cell.className} fi-ta-column-drag-ghost-cell`
        Object.assign(copy.style, { top: `${top}px`, height: `${cell.offsetHeight}px`, padding: getComputedStyle(cell).padding })
        // Only what the cell shows: a stacked table's card label is hidden by rules the copy, outside the table, would lose.
        copy.append(...[...cell.children].filter((child) => !child.matches('.column-resize-handle-bar') && getComputedStyle(child).display !== 'none').map((child) => child.cloneNode(true)))

        return copy
    }

    // Slots keep the layout from before the drag, so the shifted columns never feed back into the target.
    function columnSlots(table) {
        return headersOf(table).map((th) => ({
            th,
            left: th.offsetLeft,
            width: th.offsetWidth,
            elements: [th, ...table.querySelectorAll(`.fi-ta-cell-${CSS.escape(th.dataset.resizableColumnId)}`)],
        }))
    }

    // A neighbour swaps once the dragged column's leading edge passes its middle, the same distance either way.
    // The pinned columns keep their places.
    function dropIndex(slots, source, left) {
        const right = left + source.width
        const start = slots.indexOf(source)
        const middle = (slot) => slot.left + slot.width / 2
        const before = slots.slice(0, start).filter((slot) => middle(slot) < left).length
        const after = slots.slice(start + 1).filter((slot) => middle(slot) < right).length
        const pinned = slots.filter((slot) => slot.th.dataset.columnPinned === '1').length

        return Math.max(before + after, pinned)
    }

    function shiftColumns(slots, source, index) {
        const order = slots.filter((slot) => slot !== source)
        order.splice(index, 0, source)

        let left = slots[0].left
        order.forEach((slot) => {
            const shift = left - slot.left
            slot.elements.forEach((element) => {
                element.style.transform = shift ? `translateX(${shift}px)` : ''
            })
            left += slot.width
        })
    }

    function moveColumnCells(source, target, last) {
        source.elements.forEach((element) => {
            const row = element.parentElement
            const anchor = (target ?? last).elements.find((cell) => cell.parentElement === row)
            if (!anchor) return
            target ? row.insertBefore(element, anchor) : anchor.after(element)
        })
    }

    function clearShift(slots) {
        slots.forEach((slot) => slot.elements.forEach((element) => {
            element.style.transform = ''
        }))
    }

    // A press on a movable header drags it, except on its controls. Touch keeps swiping the table.
    function startHeaderDrag(event, th, wire) {
        if (event.button !== 0 || event.pointerType === 'touch' || !isMovable(th)) return
        if (event.target.closest('.column-resize-handle-bar')) return

        startColumnDrag(event, th, wire)
    }

    // The press that ends a drag still clicks what it lands on, and a header click would open the menu.
    function swallowNextClick() {
        const swallow = (clickEvent) => {
            clickEvent.preventDefault()
            clickEvent.stopPropagation()
        }
        window.addEventListener('click', swallow, { capture: true, once: true })
        setTimeout(() => window.removeEventListener('click', swallow, true))
    }

    // The second press of a double-click lands on what the closed menu uncovered, often a row link.
    function swallowDoubleClickTail() {
        const swallow = (clickEvent) => {
            if (clickEvent.detail < 2) return
            clickEvent.preventDefault()
            clickEvent.stopPropagation()
        }
        window.addEventListener('click', swallow, { capture: true })
        setTimeout(() => window.removeEventListener('click', swallow, true), 500)
    }

    function updateDrag(drag) {
        const { ghost, table, slots, source, grabOffset, pointer } = drag

        Object.assign(ghost.style, { left: `${pointer.x - grabOffset}px`, top: `${table.tHead.getBoundingClientRect().top}px` })
        const index = dropIndex(slots, source, pointer.x - grabOffset - table.getBoundingClientRect().left)
        if (index === drag.index) return

        drag.index = index
        shiftColumns(slots, source, index)
    }

    // Within the wrapper's edge zone the table scrolls sideways, faster the closer the pointer gets to the edge.
    function autoScrollDrag(drag) {
        const { wrapper, pointer } = drag
        drag.scrollFrame = null
        if (!drag.ghost || !wrapper) return

        const box = wrapper.getBoundingClientRect()
        const towardsLeft = AUTO_SCROLL_EDGE - (pointer.x - box.left)
        const towardsRight = AUTO_SCROLL_EDGE - (box.right - pointer.x)
        const pressure = Math.max(towardsLeft, towardsRight)
        if (pressure <= 0) return

        const before = wrapper.scrollLeft
        wrapper.scrollLeft += Math.sign(towardsRight - towardsLeft) * Math.ceil(AUTO_SCROLL_MAX_SPEED * Math.min(1, pressure / AUTO_SCROLL_EDGE))
        if (wrapper.scrollLeft === before) return

        updateDrag(drag)
        drag.scrollFrame = requestAnimationFrame(() => autoScrollDrag(drag))
    }

    function endDrag({ ghost, source, table, slots }) {
        ghost.remove()
        source.elements.forEach((element) => element.classList.remove('fi-ta-column-dragging'))
        table.classList.remove('fi-ta-reordering')
        document.body.classList.remove('reordering-column')
        clearShift(slots)
    }

    function dropColumn({ th, wire, table, wrapper, source, others, index, startIndex, pointer }) {
        const box = (wrapper ?? table).getBoundingClientRect()
        const insideTable = pointer.x >= box.left && pointer.x <= box.right && pointer.y >= box.top && pointer.y <= table.getBoundingClientRect().bottom

        if (!insideTable || index === startIndex) return

        // The cells move in the page at once, so the server's re-render arrives with nothing left to change.
        moveColumnCells(source, others[index] ?? null, others.at(-1))
        runColumnAction(() => wire.moveTableColumn(headerName(th), others[index] ? headerName(others[index].th) : null), null)
    }

    function startColumnDrag(event, th, wire) {
        const table = th.closest('table')
        const slots = columnSlots(table)
        const source = slots.find((slot) => slot.th === th)
        const startIndex = slots.indexOf(source)
        const startX = event.clientX
        const drag = {
            th,
            wire,
            table,
            slots,
            source,
            startIndex,
            wrapper: table.closest('.fi-ta-content-ctn'),
            others: slots.filter((slot) => slot !== source),
            grabOffset: startX - th.getBoundingClientRect().left,
            index: startIndex,
            pointer: { x: startX, y: event.clientY },
            ghost: null,
            scrollFrame: null,
            moveFrame: null,
        }

        // The pointer reports more often than the screen paints, so the moves in a frame shift the columns once.
        const scheduleUpdate = () => {
            drag.moveFrame ??= requestAnimationFrame(() => {
                drag.moveFrame = null
                updateDrag(drag)
            })
        }

        const onMove = (moveEvent) => {
            drag.pointer = { x: moveEvent.clientX, y: moveEvent.clientY }

            if (!drag.ghost) {
                if (Math.abs(moveEvent.clientX - startX) < DRAG_THRESHOLD) return
                window.dispatchEvent(new CustomEvent('column-menu-close'))
                window.getSelection()?.removeAllRanges()
                drag.ghost = createDragGhost(th, source.elements.slice(1))
                source.elements.forEach((element) => element.classList.add('fi-ta-column-dragging'))
                table.classList.add('fi-ta-reordering')
                document.body.classList.add('reordering-column')
            }

            scheduleUpdate()
            drag.scrollFrame ??= requestAnimationFrame(() => autoScrollDrag(drag))
        }

        const finish = (shouldDrop) => {
            document.removeEventListener('pointermove', onMove)
            document.removeEventListener('pointerup', onUp)
            document.removeEventListener('pointercancel', onCancel)
            document.removeEventListener('keydown', onKey)
            if (drag.scrollFrame) cancelAnimationFrame(drag.scrollFrame)
            if (drag.moveFrame) cancelAnimationFrame(drag.moveFrame)

            if (!drag.ghost) return

            updateDrag(drag)
            swallowNextClick()
            endDrag(drag)
            if (shouldDrop) dropColumn(drag)
        }

        const onUp = (upEvent) => {
            drag.pointer = { x: upEvent.clientX, y: upEvent.clientY }
            finish(true)
        }
        const onCancel = () => finish(false)
        const onKey = (keyEvent) => {
            if (keyEvent.key === 'Escape') finish(false)
        }

        document.addEventListener('pointermove', onMove)
        document.addEventListener('pointerup', onUp)
        document.addEventListener('pointercancel', onCancel)
        document.addEventListener('keydown', onKey)
    }

    function registerDragAnimation() {
        window.Alpine.magic('dragAnimation', () => (duration = 150) => (window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : duration))
    }

    function registerColumnMenu() {
        const clearColumnPopover = () => {
            window.columnPopoverAnchor = null
            window.columnPopoverReturn = null
        }

        document.addEventListener('livewire:navigating', clearColumnPopover)

        // A settings panel opened from the column menu sits under the column header, as the menu did.
        window.columnPopoverStyle = (panel) => {
            const rect = window.columnPopoverAnchor
            if (!rect) return ''

            const viewportWidth = document.documentElement.clientWidth
            const viewportHeight = document.documentElement.clientHeight
            const width = Math.min(parseFloat(getComputedStyle(panel).width) || 352, viewportWidth - 16)
            const left = Math.max(8, Math.min(rect.left, viewportWidth - width - 8))
            const top = Math.max(8, Math.min(rect.bottom + 4, Math.max(8, viewportHeight - 240)))

            return `top: ${top}px; left: ${left}px; max-height: calc(100dvh - ${top + 8}px)`
        }

        window.Alpine.data('tableColumnMenu', () => ({
            column: null,
            trigger: null,
            anchor: null,
            panel: null,
            hideable: false,
            sortable: false,
            sorted: null,
            movable: false,
            pinned: false,
            canMoveLeft: false,
            canMoveRight: false,
            before: { left: null, right: null },
            neighbour: null,
            valueAction: null,
            attribute: null,
            top: 0,
            left: 0,

            focusLeft(event) {
                const next = event.relatedTarget

                if (next && !this.panel.contains(next) && next !== this.trigger) this.close(false)
            },

            refresh() {
                const column = this.anchor?.isConnected
                    ? this.anchor
                    : headersOf(this.$el.closest('.fi-ta')).find((header) => headerName(header) === this.column)

                if (!column) {
                    this.close(false)

                    return false
                }

                this.anchor = column
                Object.assign(this, moveTargets(column))

                return true
            },

            open(detail) {
                if (this.column === detail.column) {
                    this.close(true)

                    return
                }

                pendingColumnFocus = null
                this.close(false)

                // Placed by its start edge in the same update that shows it, so it never appears elsewhere first.
                // A hidden panel still reports its CSS width, which keeps it on screen beside a column at the left edge.
                const rect = detail.anchor.getBoundingClientRect()
                const width = parseFloat(getComputedStyle(this.panel).width) || 0
                // The viewport width without a classic scrollbar, which `fixed` positioning also excludes.
                const viewportWidth = document.documentElement.clientWidth
                // Kept inside the table's own left edge, so the sidebar beside the table never covers it.
                const minLeft = Math.max(8, (this.$el.closest('.fi-ta')?.getBoundingClientRect().left ?? 0) + 8)
                const left = Math.max(minLeft, Math.min(rect.left, viewportWidth - width - 8))
                Object.assign(this, detail, { top: rect.bottom + 4, left })
                this.trigger.setAttribute('aria-expanded', 'true')

                // Alpine reveals the menu sections a frame after the update, so the height is read then.
                this.$nextTick(() => requestAnimationFrame(() => {
                    if (this.column !== detail.column) return

                    this.top = this.verticalPosition(rect)
                    this.$nextTick(() => this.items()[0]?.focus())
                }))
            },

            verticalPosition(rect) {
                const height = this.panel.offsetHeight
                const viewportHeight = document.documentElement.clientHeight
                const below = rect.bottom + 4
                const above = rect.top - 4 - height

                if (below + height <= viewportHeight - 8) return below

                return above >= 8 ? above : Math.max(8, viewportHeight - height - 8)
            },

            items() {
                return [...this.panel.querySelectorAll('[role^="menuitem"]')].filter((item) => !item.disabled && item.offsetParent !== null)
            },

            step(delta) {
                stepFocus(this.items(), delta)
            },

            close(returnFocus) {
                if (this.column === null) return
                const trigger = this.trigger?.isConnected
                    ? this.trigger
                    : columnHandle(this.$el.closest('.fi-ta'), this.column)
                trigger?.setAttribute('aria-expanded', 'false')
                if (returnFocus) trigger?.focus()
                this.column = null
            },

            choose(run, focusColumn) {
                runColumnAction(run, focusColumn)
                this.close(false)
                swallowDoubleClickTail()
            },

            sortBy(direction) {
                const column = this.column
                const sorts = sortsOf(this.$el.closest('.fi-ta'))
                const next = sorts.some((sort) => sort.column === column)
                    ? sorts.map((sort) => (sort.column === column ? { column, direction } : sort))
                    : [{ column, direction }, ...sorts]

                this.choose(() => this.$wire.setFilterBarSorts(next), column)
            },

            editLabel() {
                const column = this.column

                labelFocus = { target: (table) => columnHandle(table, column), opened: false }
                this.choose(() => this.$wire.mountAction('editTableColumnLabel', { column }), null)
            },

            openSettingsPopover(action) {
                const table = this.$el.closest('.fi-ta')
                const column = this.column
                const attribute = this.attribute
                window.columnPopoverAnchor = this.anchor?.getBoundingClientRect() ?? null
                window.columnPopoverReturn = () => {
                    window.columnPopoverAnchor = null
                    window.columnPopoverReturn = null
                    columnHandle(table, column)?.click()
                }
                this.choose(() => this.$wire.mountAction(action, { attribute }), null)
            },
        }))
    }

    function registerViewSettings() {
        window.Alpine.data('viewSettingsColumns', () => {
            let panel

            return {
                ...window.viewSettingsAddPanel({
                    root: () => panel,
                    items: '[data-view-settings-add-item]',
                    key: 'attribute',
                    back: '[data-view-settings-back]',
                    pick: 'show',
                }),
                adding: false,
                menu: null,
                locked: false,
                placed: false,
                trigger: null,
                top: 0,
                left: 0,

                init() {
                    panel = this.$el

                    // The dropdown reopens on the list, whatever the member left open.
                    panel.closest('.fi-dropdown-panel')?.addEventListener('dropdown-opened', (event) => {
                        this.resetAdd()

                        if (event.detail.shouldAutofocus) {
                            this.$nextTick(() => this.listControls()[0]?.focus())
                        }
                    })

                    // A pinned column keeps its place, so nothing is dropped across one.
                    this.$nextTick(() => panel.querySelector('.fi-view-settings-list')?.sortable?.option('onMove', (event) => !event.related.hasAttribute('data-column-pinned')))
                },

                reorder(event) {
                    if (event.oldDraggableIndex === event.newDraggableIndex) return

                    this.$wire.moveTableColumn(event.item.dataset.column, event.item.nextElementSibling?.dataset.column ?? null)
                },

                openMenu(button) {
                    const row = button.closest('[data-column]')

                    if (this.menu === row.dataset.column) {
                        this.closeMenu(true)

                        return
                    }

                    this.trigger = button
                    this.menu = row.dataset.column
                    this.locked = row.hasAttribute('data-column-locked')
                    this.placed = false

                    // Measured a frame after Alpine reveals it: before that its height reads 0 and it never flips above.
                    this.$nextTick(() => requestAnimationFrame(() => {
                        if (this.menu === null) return

                        this.placeMenu(button.getBoundingClientRect())
                        this.placed = true
                        this.$nextTick(() => requestAnimationFrame(() => this.menuItems()[0]?.focus({ preventScroll: true })))
                    }))
                },

                placeMenu(rect) {
                    const menu = this.$refs.rowMenu
                    const viewportWidth = document.documentElement.clientWidth
                    const viewportHeight = document.documentElement.clientHeight
                    const below = rect.bottom + 4
                    const above = rect.top - 4 - menu.offsetHeight

                    this.left = Math.max(8, Math.min(rect.left, viewportWidth - menu.offsetWidth - 8))
                    this.top = below + menu.offsetHeight <= viewportHeight - 8 || above < 8 ? Math.min(below, Math.max(8, viewportHeight - menu.offsetHeight - 8)) : above
                },

                menuItems() {
                    return [...this.$refs.rowMenu.querySelectorAll('[role="menuitem"]')].filter((item) => item.offsetParent !== null)
                },

                step(delta) {
                    stepFocus(this.menuItems(), delta)
                },

                listControls() {
                    return [...panel.querySelectorAll('[data-view-settings-menu], [data-view-settings-add]')].filter((control) => control.offsetParent !== null)
                },

                stepList(delta) {
                    stepFocus(this.listControls(), delta)
                },

                focusLeft(event) {
                    const next = event.relatedTarget

                    if (next && !this.$refs.rowMenu.contains(next) && next !== this.trigger) this.closeMenu(false)
                },

                closeMenu(returnFocus) {
                    if (this.menu === null) return

                    const trigger = this.trigger
                    this.menu = null

                    if (returnFocus) trigger?.focus()
                },

                editLabel() {
                    const column = this.menu

                    this.closeMenu(false)
                    labelFocus = { target: () => document.querySelector('.fi-view-settings-trigger'), opened: false }
                    this.$wire.mountAction('editTableColumnLabel', { column })
                },

                createAttribute() {
                    this.closeMenu(false)
                    labelFocus = { target: () => document.querySelector('.fi-view-settings-trigger'), opened: false }
                    this.$wire.mountAction('createTableAttribute')
                },

                async remove() {
                    const column = this.menu
                    const row = panel.querySelector(`[data-column="${CSS.escape(column)}"]`)
                    const neighbour = row?.nextElementSibling ?? row?.previousElementSibling

                    this.closeMenu(false)
                    await this.$wire.hideTableColumn(column)

                    this.$nextTick(() => (neighbour?.isConnected ? neighbour.querySelector('[data-view-settings-menu]') : null)?.focus())
                },

                openAdd() {
                    this.closeMenu(false)
                    this.adding = true
                    this.$nextTick(() => requestAnimationFrame(() => this.focusAddStart()))
                },

                closeAdd() {
                    this.resetAdd()
                    this.$nextTick(() => requestAnimationFrame(() => panel.querySelector('[data-view-settings-add]').focus()))
                },

                resetAdd() {
                    this.adding = false
                    this.query = ''
                },

                async show(name) {
                    if (this.pending.includes(name)) return

                    this.pending.push(name)

                    try {
                        await this.$wire.toggleTableColumn(name)
                    } finally {
                        this.pending = this.pending.filter((pending) => pending !== name)
                        this.revision++
                    }

                    this.$nextTick(() => this.focusAddStart())
                },
            }
        })
    }

    // The Add column menu the actions column's header opens: show a hidden attribute, or create one of a picked type.
    // It sits outside the table, so the table's sideways scroll never clips it, and is placed under its trigger.
    function registerAddColumn() {
        window.Alpine.data('tableAddColumn', () => {
            let panel

            return {
                ...window.viewSettingsAddPanel({
                    root: () => panel,
                    items: '[data-add-column-item]',
                    key: 'attribute',
                    pick: 'show',
                    search: '[data-add-column-search]',
                    create: '[data-add-column-create]',
                }),
                creating: false,
                trigger: null,
                placed: false,
                at: null,
                top: 0,
                left: 0,

                init() {
                    panel = this.$el
                },

                // There is no back button here, so a touch screen focuses nothing rather than zoom into the search box.
                focusAddStart() {
                    if (!window.avoidsSearchFocus()) panel.querySelector('[data-add-column-search]')?.focus({ preventScroll: true })
                },

                open(trigger) {
                    if (this.trigger === trigger) {
                        this.close(true)

                        return
                    }

                    this.close(false)
                    this.trigger = trigger
                    this.creating = false
                    this.query = ''
                    this.placed = false
                    trigger.setAttribute('aria-expanded', 'true')

                    // Measured a frame after Alpine reveals it: before that its size reads 0.
                    this.$nextTick(() => requestAnimationFrame(() => {
                        if (this.trigger !== trigger) return

                        this.place()
                        this.placed = true
                        this.$nextTick(() => this.focusAddStart())
                    }))
                },

                // Opens on the side with room for it, or the roomier side, and stops 16px short of the window edge.
                place() {
                    const rect = this.trigger.getBoundingClientRect()
                    const viewportWidth = document.documentElement.clientWidth
                    const roomBelow = document.documentElement.clientHeight - rect.bottom - 20
                    const roomAbove = rect.top - 20

                    panel.style.removeProperty('--menu-room')
                    const opensBelow = panel.offsetHeight <= roomBelow || roomBelow >= roomAbove
                    panel.style.setProperty('--menu-room', `${opensBelow ? roomBelow : roomAbove}px`)

                    // The Add column header is the last column, so the menu opens leftwards from its button, clear of the window edge.
                    this.left = Math.max(8, Math.min(rect.right - panel.offsetWidth, viewportWidth - panel.offsetWidth - 8))
                    this.top = opensBelow ? rect.bottom + 2 : rect.top - 2 - panel.offsetHeight
                    this.at = this.spot()
                },

                spot() {
                    const { left, top } = this.trigger.getBoundingClientRect()

                    return `${Math.round(left)}:${Math.round(top)}`
                },

                // Focusing the button after a pick scrolls the table to it, and that event can reach a menu already
                // open again, so only a moved button closes it.
                scrolled() {
                    if (this.trigger !== null && this.placed && this.spot() !== this.at) this.close(false)
                },

                close(returnFocus) {
                    if (this.trigger === null) return

                    const trigger = this.trigger
                    this.trigger = null
                    trigger.setAttribute('aria-expanded', 'false')

                    if (returnFocus && trigger.isConnected) trigger.focus()
                },

                openCreate() {
                    this.creating = true
                    this.$nextTick(() => requestAnimationFrame(() => {
                        this.place()
                        panel.querySelector('[data-add-column-type]')?.focus()
                    }))
                },

                closeCreate() {
                    this.creating = false
                    this.$nextTick(() => requestAnimationFrame(() => {
                        this.place()
                        panel.querySelector('[data-add-column-create]')?.focus()
                    }))
                },

                stepTypes(delta) {
                    stepFocus([...panel.querySelectorAll('[data-add-column-type]')], delta)
                },

                create(type) {
                    labelFocus = { target: (table) => table.querySelector('[data-add-column-trigger]'), opened: false }
                    this.$wire.mountAction('createTableAttribute', { type })
                },

                async show(name) {
                    if (this.pending.includes(name)) return

                    this.pending.push(name)
                    this.close(false)

                    try {
                        await this.$wire.toggleTableColumn(name)
                    } finally {
                        this.pending = this.pending.filter((pending) => pending !== name)
                        this.revision++
                    }

                    // The morph redraws the header, so focus goes to the new button, not the one that was replaced.
                    document.querySelector('[data-add-column-trigger]')?.focus()
                },
            }
        })
    }

    function registerResizableColumn() {
        wireStickyHeaders()
        window.Alpine.data('resizableColumn', (columnName, columnId, min, max) => ({
            columnName,
            // Relationship columns keep the dot in Filament's cell class (`user.name`).
            cellSelector: `.fi-ta-cell-${CSS.escape(columnId)}`,
            column: null,
            table: null,
            tableWrapper: null,
            handleBar: null,

            init() {
                this.column = this.$el
                this.table = this.$el.closest('.fi-ta-table')
                this.tableWrapper = this.$el.closest('.fi-ta-content-ctn')
                if (!this.column || !this.table || !this.tableWrapper) return

                this.column.classList.add('fi-ta-resizable-header')

                lockTable(this.table)
                wrapHeaderLabel(this.column)
                this.createHandle()
                this.createColumnControls()

                // Alpine re-runs init when the header's x-data changes, so the listener is bound once.
                if (!this.column.reorderListenerBound) {
                    this.column.reorderListenerBound = true
                    this.column.addEventListener('pointerdown', (e) => startHeaderDrag(e, this.column, this.$wire))
                    // Captured, so Filament's own `wire:click` on the sort control never receives the click.
                    // That click is replayed on the header, so the listeners above it still hear a header click.
                    this.column.addEventListener('click', (e) => {
                        if (e.target.closest('.column-resize-handle-bar')) return

                        if (e.target.closest('.fi-ta-header-cell-sort-btn')) {
                            e.preventDefault()
                            e.stopPropagation()
                            this.column.click()

                            return
                        }

                        this.openMenu(headerTrigger(this.column))
                    }, true)
                }
            },

            createColumnControls() {
                const trigger = headerTrigger(this.column)

                if (!trigger) return

                releaseSortButton(this.column)
                trigger.setAttribute('data-column-menu-trigger', '')
                trigger.setAttribute('aria-haspopup', 'menu')
                trigger.setAttribute('aria-expanded', 'false')

                if (!trigger.classList.contains('fi-ta-header-cell-sort-btn')) {
                    trigger.setAttribute('role', 'button')
                    trigger.tabIndex = 0
                }

                if (trigger.columnMenuBound) return

                trigger.columnMenuBound = true
                trigger.addEventListener('keydown', (e) => {
                    if ((e.key === 'Enter' || e.key === ' ') && trigger.matches('.fi-ta-resizable-label')) {
                        e.preventDefault()
                        this.openMenu(trigger)
                    } else if (isMovable(this.column)) {
                        this.moveByKey(e)
                    }
                })
            },

            openMenu(trigger) {
                window.dispatchEvent(new CustomEvent('column-menu-open', {
                    detail: {
                        column: columnName,
                        trigger,
                        anchor: this.column,
                        hideable: this.column.dataset.columnHideable === '1',
                        sortable: this.column.dataset.columnSortable === '1',
                        sorted: sortsOf(this.column.closest('.fi-ta')).find((sort) => sort.column === columnName)?.direction ?? null,
                        pinned: this.column.dataset.columnPinned === '1',
                        valueAction: this.column.querySelector('[data-column-value-action]')?.dataset.columnValueAction ?? null,
                        attribute: this.column.querySelector('[data-column-attribute]')?.dataset.columnAttribute ?? null,
                        ...moveTargets(this.column),
                    },
                }))
            },

            moveByKey(event) {
                if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return
                event.preventDefault()
                event.stopPropagation()

                const targets = moveTargets(this.column)
                const isLeft = event.key === 'ArrowLeft'
                if (isLeft ? !targets.canMoveLeft : !targets.canMoveRight) return

                runColumnAction(() => this.$wire.moveTableColumn(columnName, isLeft ? targets.before.left : targets.before.right), columnName)
            },

            createHandle() {
                const existing = this.column.querySelector('.column-resize-handle-bar')
                if (existing) existing.remove()

                // Mouse-only for now, so it stays out of the tab order.
                const handle = Object.assign(document.createElement('button'), {
                    type: 'button',
                    tabIndex: -1,
                    className: 'column-resize-handle-bar',
                    title: window.filamentData?.resizeColumnHint ?? '',
                })
                handle.setAttribute('aria-label', window.filamentData?.resizeColumnLabel ?? '')
                // A pointer control: a screen reader would reach it and find nothing to activate.
                handle.setAttribute('aria-hidden', 'true')
                this.handleBar = handle
                this.column.appendChild(handle)
                handle.addEventListener('pointerdown', (e) => this.startResize(e))
                handle.addEventListener('dblclick', (e) => {
                    e.preventDefault()
                    e.stopPropagation()
                    this.autoFit()
                })
            },

            startResize(event) {
                if (event.button !== 0) return
                event.preventDefault()
                event.stopPropagation()
                if (document.activeElement?.closest('thead')) document.activeElement.blur()
                this.handleBar.classList.add('active')
                document.body.classList.add('resizing-column')

                const startX = event.pageX
                const startColumnWidth = this.column.offsetWidth
                // In the wrapper's content coordinates the column's left edge does not move with
                // scrollLeft, so the guideline sits at contentLeftEdge + currentWidth.
                const wrapperRect = this.tableWrapper.getBoundingClientRect()
                const contentLeftEdge =
                    this.column.getBoundingClientRect().left - wrapperRect.left + this.tableWrapper.scrollLeft
                const guidelineHeight = this.table.offsetHeight
                let currentWidth = startColumnWidth
                let widthFrame = null

                // Pointer moves outpace the screen, so the cells are restyled once per frame.
                const flushWidth = () => {
                    if (widthFrame === null) return
                    cancelAnimationFrame(widthFrame)
                    widthFrame = null
                    this.applyWidth(currentWidth)
                }

                const onMove = (moveEvent) => {
                    if (moveEvent.pointerId !== event.pointerId || moveEvent.pageX === startX) return
                    currentWidth = Math.round(
                        Math.min(
                            max,
                            Math.max(min, startColumnWidth + (moveEvent.pageX - startX)),
                        ),
                    )
                    widthFrame ??= requestAnimationFrame(() => {
                        widthFrame = null
                        this.applyWidth(currentWidth)
                    })
                    moveDragOverlay(this.tableWrapper, contentLeftEdge + currentWidth, guidelineHeight)
                }

                const onUp = (upEvent) => {
                    if (upEvent.pointerId !== event.pointerId) return
                    if (Math.abs(upEvent.pageX - startX) >= DRAG_THRESHOLD) swallowNextClick()
                    flushWidth()
                    this.handleBar.classList.remove('active')
                    document.body.classList.remove('resizing-column')
                    hideDragOverlay()
                    if (currentWidth !== startColumnWidth) {
                        this.saveWidth(currentWidth)
                    }
                    document.removeEventListener('pointermove', onMove)
                    document.removeEventListener('pointerup', onUp)
                    document.removeEventListener('pointercancel', onUp)
                }

                document.addEventListener('pointermove', onMove)
                document.addEventListener('pointerup', onUp)
                document.addEventListener('pointercancel', onUp)
            },

            applyWidth(width) {
                const headerStyle = `min-width: ${width}px; width: ${width}px; max-width: ${width}px`
                const cellStyle = `${headerStyle}; overflow: hidden`

                this.column.style.cssText = headerStyle
                this.column.dataset.resizableWidth = String(width)
                this.table.querySelectorAll(this.cellSelector).forEach((cell) => {
                    cell.style.cssText = cellStyle
                    cell.dataset.resizableWidth = String(width)
                })
                // The style reset above clears a pinned cell's `left`, and only a pinned column moves the pins after it.
                if (this.column.dataset.columnPinned === '1') applyPinnedOffsets(this.table)
                scheduleSizingUpdate(this.table)
            },

            // Saved on release, not after a delay: a sort sent before the save re-renders the old width.
            saveWidth(width) {
                this.$wire.updateResizableColumnWidth(columnName, String(width))
            },

            // `table-layout: fixed` never sizes a column to its content, so the header label and each
            // cell's content are laid out at their natural width and measured, icons and padding included.
            autoFit() {
                const width = this.measureContentWidth()
                this.applyWidth(width)
                this.saveWidth(width)
            },

            measureContentWidth() {
                const label = this.column.querySelector(':scope > .fi-ta-resizable-label')
                // A stacked table puts the card's hidden label first in each cell, so the value sits in its own wrapper.
                const contents = [...this.table.querySelectorAll(this.cellSelector)]
                    .map((cell) => cell.querySelector(':scope > .fi-ta-cell-content')?.firstElementChild ?? cell.firstElementChild)
                    .filter(Boolean)

                const insets = [this.column, ...contents.map((content) => content.closest('td'))].map(horizontalInset)
                const widths = naturalWidths([label, ...contents])
                const widest = Math.max(...widths.map((width, index) => width + insets[index]))

                return Math.ceil(Math.min(max, Math.max(min, widest)))
            },
        }))
    }

    // A new page starts the rows' scroll box at the top, since the footer that was clicked sits after the last row.
    // Not Filament's scrollToTopOnPageChange: it also fires on every sort and filter, and jumps the page on phones.
    function registerPaginationFooter() {
        window.Alpine.data('tablePaginationFooter', () => {
            let unwatchPage = null
            let resizeObserver = null

            return {
                init() {
                    const box = this.$el.closest('.fi-ta-content-ctn')
                    if (!box) return

                    unwatchPage = this.$wire.$watch('paginators', () => {
                        box.scrollTo({ top: 0 })
                        // On a phone the page scrolls, not the table.
                        window.phoneScreen.matches && window.scrollTo({ top: 0 })
                    })

                    // Not a container query: containment on the box makes Floating UI flip the popovers in its cells.
                    resizeObserver = new ResizeObserver(() => this.$el.style.setProperty('--table-visible-width', `${box.clientWidth}px`))
                    resizeObserver.observe(box)
                },

                destroy() {
                    unwatchPage?.()
                    resizeObserver?.disconnect()
                },
            }
        })
    }

    // `morphed` fires once per component after the morph settles. `morph.updated` fires per node
    // mid-morph, and the rest of the same pass strips what it adds.
    document.addEventListener('livewire:init', () => window.Livewire.hook('morphed', rebuildResizableTablesAfterMorph))

    if (window.Alpine && window.Alpine.version) {
        registerDragAnimation()
        registerResizableColumn()
        registerColumnMenu()
        registerViewSettings()
        registerAddColumn()
        registerPaginationFooter()
    } else {
        document.addEventListener('alpine:init', registerDragAnimation)
        document.addEventListener('alpine:init', registerResizableColumn)
        document.addEventListener('alpine:init', registerColumnMenu)
        document.addEventListener('alpine:init', registerViewSettings)
        document.addEventListener('alpine:init', registerAddColumn)
        document.addEventListener('alpine:init', registerPaginationFooter)
    }
})()
