@props(['gap' => 'gap-x-3'])

<div
    {{ $attributes->class(['flex min-w-0 items-center overflow-hidden max-sm:flex-wrap max-sm:gap-y-2 max-sm:overflow-visible', $gap]) }}
    x-data="{
        hidden: [],
        observer: null,
        stopMorphed: null,
        measure() {
            if (! this.$el.isConnected) {
                return
            }

            const gap = parseFloat(getComputedStyle(this.$el).columnGap) || 0
            const items = [...this.$el.querySelectorAll('[data-value]')]
            const room = this.$el.clientWidth

            items.forEach((item) => { item.hidden = false; item.style.maxWidth = '' })

            if (window.phoneScreen?.matches) {
                items.forEach((item) => item.style.maxWidth = '100%')
                this.hidden = []

                return
            }

            const widths = items.map((item) => item.offsetWidth)
            let shown = items.length

            if (widths.reduce((sum, width) => sum + width, 0) + gap * (items.length - 1) > room) {
                const more = this.$refs.more.offsetWidth + gap
                let used = 0
                shown = 0

                for (const width of widths) {
                    if (used + width + (shown ? gap : 0) + more > room) break
                    used += width + (shown ? gap : 0)
                    shown++
                }

                shown = Math.max(1, shown)
                items[0].style.maxWidth = `${room - (shown < items.length ? more : 0)}px`
            }

            items.forEach((item, index) => item.hidden = index >= shown)
            this.hidden = items.slice(shown).map((item) => item.dataset.value)
        },
        init() {
            this.$nextTick(() => this.measure())
            this.observer = new ResizeObserver(() => requestAnimationFrame(() => this.measure()))
            this.observer.observe(this.$el)
            this.stopMorphed = Livewire.hook('morphed', ({ el }) => el.contains(this.$el) && this.measure())
        },
        destroy() {
            this.observer?.disconnect()
            this.stopMorphed?.()
        },
    }"
>
    {{ $slot }}

    <span
        x-ref="more"
        class="shrink-0 text-sm text-gray-500 dark:text-gray-400"
        x-bind:class="{ 'invisible absolute': ! hidden.length }"
        x-text="@js(__('custom-attributes::custom-attributes.values.more', ['count' => ':count'])).replace(':count', hidden.length)"
        x-tooltip="{ content: hidden.join(', '), theme: $store.theme }"
    ></span>
</div>
