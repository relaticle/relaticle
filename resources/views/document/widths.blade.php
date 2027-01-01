<script>
    window.resizableWidths = {
        'sidebar-width': { property: '--sidebar-width', min: 220, max: 360, collapsedProperty: '--sidebar-collapsed-width' },
        'record-rail-width': { property: '--record-rail-width', min: 320, max: 560 },
        'chat-panel-width': { property: '--chat-panel-width', min: 360, max: 720 },
    }

    // Storage throws in Safari private mode and with site data blocked.
    window.resizableWidthStore = {
        read(storageKey) {
            const { min, max } = window.resizableWidths[storageKey]
            let width = null

            try {
                width = Number(localStorage.getItem(storageKey))
            } catch {}

            return width >= min && width <= max ? width : null
        },
        write(storageKey, width) {
            try {
                width === null ? localStorage.removeItem(storageKey) : localStorage.setItem(storageKey, width)
            } catch {}
        },
    }

    Object.entries(window.resizableWidths).forEach(([storageKey, { property }]) => {
        const width = window.resizableWidthStore.read(storageKey)

        if (width !== null) {
            document.documentElement.style.setProperty(property, `${width}px`)
        }
    })
</script>
