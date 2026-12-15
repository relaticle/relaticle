@php
    $entries = array_values($getState() ?? []);
    $visibleEntries = array_slice($entries, 0, 1);
    $hiddenCount = max(0, count($entries) - 1);
@endphp

<div
    x-data="{
        copiedIndex: null,
        entries: @js($hiddenCount > 0 ? $entries : []),
        opened: false,

        isOpen() {
            return this.$refs.panel?._x_isShown === true;
        },

        togglePanel() {
            this.opened = true;
            this.$refs.panel?.toggle(this.$refs.trigger);
        },

        copyLabel(label) {
            return @js(__('custom-attributes::custom-attributes.values.copy', ['value' => ':value'])).replace(':value', label);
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
    @class(['fi-ta-text relative', 'cursor-pointer' => $hiddenCount > 0])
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
                {{-- The items are built on first open, so a row never carries a link and two icons per hidden value. --}}
                <template x-if="opened">
                    <div class="max-h-menu-max overflow-y-auto">
                        <template x-for="(entry, index) in entries" :key="index">
                            <div role="menuitem" class="flex min-h-menu-row items-center rounded-menu-item px-2 transition-colors hover:bg-gray-50 dark:hover:bg-gray-800">
                                <div class="group/value relative inline-flex min-w-0 items-center rounded py-0.5 transition-colors hover:bg-gray-100 dark:hover:bg-gray-700">
                                    <a
                                        :href="entry.href"
                                        :target="entry.external ? '_blank' : null"
                                        :rel="entry.external ? 'noopener noreferrer' : null"
                                        :title="entry.label"
                                        x-text="entry.label"
                                        x-on:click.stop
                                        class="block max-w-full truncate text-sm text-primary-600 underline decoration-gray-300 decoration-1 underline-offset-2 dark:text-primary-400 dark:decoration-gray-600"
                                    ></a>
                                    <button
                                        type="button"
                                        x-on:click.stop="copyToClipboard(entry.copy, index, $event)"
                                        :aria-label="copyLabel(entry.label)"
                                        class="absolute right-0 top-1/2 -translate-y-1/2 rounded-r bg-gradient-to-r from-gray-100/90 via-gray-100/100 to-gray-100 py-0.5 pl-2 pr-1 opacity-0 transition-opacity duration-300 focus:opacity-100 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-1 group-hover/value:opacity-100 dark:from-gray-700/0 dark:via-gray-700/70 dark:to-gray-700"
                                    >
                                        <x-filament::icon icon="lucide-copy" x-show="copiedIndex !== index" class="size-menu-icon text-primary-500" aria-hidden="true" />
                                        <x-filament::icon icon="lucide-check" x-show="copiedIndex === index" x-cloak class="size-menu-icon text-green-500" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        @endif
    @endif
</div>
