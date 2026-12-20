@php
    $entries = array_values($getState() ?? []);
    $visibleEntries = array_slice($entries, 0, 1);
    $hiddenCount = max(0, count($entries) - 1);
@endphp

<div
    x-data="{
        copiedIndex: null,

        isOpen() {
            return this.$refs.panel?._x_isShown === true;
        },

        togglePanel() {
            this.$refs.panel?.toggle(this.$refs.trigger);
        },

        closePanel() {
            this.$refs.panel?.close();
        },

        copyToClipboard(text, index, event) {
            event.preventDefault();
            event.stopPropagation();
            window.navigator.clipboard.writeText(text);
            this.copiedIndex = index;
            this.$refs.announcer.textContent = @js(__('custom-attributes::custom-attributes.values.copied')).replace(':value', text);
            setTimeout(() => {
                this.copiedIndex = null;
            }, 2000);
        },
    }"
    x-on:keydown.esc="isOpen() && (closePanel(), $event.stopPropagation())"
    x-on:click.outside="closePanel()"
    @if ($hiddenCount > 0)
        x-ref="trigger"
        :aria-expanded="isOpen() ? 'true' : 'false'"
        aria-haspopup="menu"
        :aria-controls="$id('panel')"
        x-on:click="togglePanel()"
        x-on:keydown.enter.prevent="togglePanel()"
        x-on:keydown.space.prevent="togglePanel()"
    @endif
    {{ $getExtraAttributeBag()->class(['fi-ta-text relative', 'cursor-pointer' => $hiddenCount > 0]) }}
>
    <div x-ref="announcer" aria-live="polite" aria-atomic="true" class="sr-only"></div>

    @if (filled($entries))
        <div class="inline-flex max-w-full items-center gap-x-2 text-left">
            @foreach ($visibleEntries as $index => $entry)
                @include('custom-attributes::tables.columns.partials.linked-value', ['entry' => $entry, 'copyKey' => "'visible-{$index}'", 'iconSize' => 'size-3.5'])
            @endforeach

            @if ($hiddenCount > 0)
                <span class="shrink-0 whitespace-nowrap text-sm text-gray-400 dark:text-gray-500" aria-hidden="true">+{{ $hiddenCount }}</span>
                <span class="sr-only">{{ __('custom-attributes::custom-attributes.values.more_hidden', ['count' => $hiddenCount]) }}</span>
            @endif
        </div>

        @if ($hiddenCount > 0)
            <div
                x-cloak
                x-float.placement.bottom-start.flip.offset.teleport="{ offset: 4 }"
                x-transition:enter-start="opacity-0"
                x-transition:leave-end="opacity-0"
                x-ref="panel"
                role="menu"
                :id="$id('panel')"
                aria-label="{{ $menuLabel }}"
                class="absolute z-50 w-64 rounded-menu bg-white p-1 shadow-lg ring-1 ring-gray-950/5 transition dark:bg-gray-900 dark:ring-white/10"
            >
                <div class="max-h-menu-max overflow-y-auto">
                    @foreach ($entries as $index => $entry)
                        <div role="menuitem" class="flex min-h-menu-row items-center rounded-menu-item px-2 transition-colors hover:bg-gray-50 dark:hover:bg-gray-800">
                            @include('custom-attributes::tables.columns.partials.linked-value', ['entry' => $entry, 'copyKey' => (string) $index, 'iconSize' => 'size-menu-icon'])
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    @endif
</div>
