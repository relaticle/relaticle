{{-- The menu opens upward, so its room is the space above the trigger. --}}
<div
    x-data="{
        menuOpen: false,
        toggleMenu() {
            this.$root.style.setProperty('--menu-room', `${this.$refs.modelTrigger.getBoundingClientRect().top - 24}px`);
            this.menuOpen = ! this.menuOpen;
        },
        close() {
            this.menuOpen = false;
        },
    }"
    x-on:keydown.escape.window="menuOpen = false"
    x-effect="if (!menuOpen) lockedModelHint = false"
    class="relative"
    data-model-picker
>
    <button
        type="button"
        x-ref="modelTrigger"
        x-on:click="toggleMenu()"
        class="chat-button h-chat-control gap-1 border px-2 max-sm:h-chat-touch"
        :class="menuOpen
            ? 'border-[var(--border-default)] bg-[var(--surface-control-hover-bg)] text-gray-900 dark:text-white'
            : 'border-transparent bg-transparent text-gray-600 hover:border-[var(--border-default)] hover:bg-[var(--surface-control-hover-bg)] hover:text-gray-900 dark:text-gray-300 dark:hover:text-white'"
        :aria-expanded="menuOpen"
        aria-haspopup="listbox"
        aria-label="{{ __('Select AI model') }}"
    >
        <span
            x-show="selectedModel !== 'auto' && providerIconHtml(modelProvider(selectedModel))"
            x-html="providerIconHtml(modelProvider(selectedModel))"
            :class="providerIconColor(modelProvider(selectedModel)) + ' inline-flex size-3.5 shrink-0 items-center justify-center'"
            aria-hidden="true"
        ></span>
        <span x-text="modelLabel(selectedModel)"></span>
        <x-lucide-chevrons-up-down class="size-3" aria-hidden="true" />
    </button>
    <div
        x-show="menuOpen"
        x-cloak
        x-on:click.away="menuOpen = false"
        x-transition:enter="motion-safe:transition motion-safe:ease-out motion-safe:duration-100"
        x-transition:enter-start="motion-safe:opacity-0"
        x-transition:enter-end="motion-safe:opacity-100"
        class="chat-menu-panel absolute bottom-full end-0 z-10 mb-2 flex max-h-[min(var(--spacing-menu-max),var(--menu-room,100dvh))] w-64 flex-col overflow-hidden"
        data-model-menu
        data-menu-panel
        data-sheet
        x-bind:data-open="menuOpen"
    >
        @include('filament.app.sheet-bar', ['title' => __('Select AI model')])

        <div role="listbox" aria-label="{{ __('AI model options') }}" class="min-h-0 overflow-y-auto overscroll-contain" data-model-options>
            <template x-for="opt in modelOptions" :key="opt.value">
                <button
                    type="button"
                    role="option"
                    :aria-selected="selectedModel === opt.value"
                    :aria-disabled="! allowedModels.includes(opt.value)"
                    x-on:click="selectModel(opt.value); if (allowedModels.includes(opt.value)) menuOpen = false"
                    class="chat-menu-row max-sm:min-h-12 max-sm:gap-3 max-sm:px-3 max-sm:text-base"
                    :class="allowedModels.includes(opt.value) ? 'text-gray-950 dark:text-white' : 'cursor-default text-gray-500 dark:text-gray-400'"
                    data-model-option
                >
                    <span
                        x-html="providerIconHtml(opt.provider)"
                        :class="providerIconColor(opt.provider) + ' inline-flex size-menu-icon shrink-0 items-center justify-center'"
                        aria-hidden="true"
                        data-model-option-icon
                    ></span>
                    <span class="flex-1 truncate" :title="opt.label" x-text="opt.label"></span>
                    <span
                        x-show="! allowedModels.includes(opt.value)"
                        class="ms-auto inline-flex shrink-0 items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[length:var(--text-micro)] font-medium text-amber-700 dark:bg-amber-900/30 dark:text-amber-300"
                    >
                        <x-lucide-lock class="size-2.5" aria-hidden="true" />
                        <span x-text="paymentLocked ? @js(__('Locked')) : @js(__('Pro'))"></span>
                    </span>
                    <x-lucide-check
                        x-show="selectedModel === opt.value && allowedModels.includes(opt.value)"
                        class="fi-menu-check"
                        aria-hidden="true"
                    />
                </button>
            </template>
        </div>

        {{-- Inline upsell hint after clicking a locked model: replaces a
             dispatched event nothing listened for (the click was a silent no-op). --}}
        <div
            x-show="lockedModelHint"
            x-cloak
            role="status"
            class="mt-1 shrink-0 border-t border-[var(--border-subtle)] px-2 pt-2 pb-1 text-xs text-gray-500 dark:text-gray-400"
        >
            <span x-show="paymentLocked">{{ __('Premium models unlock after your first subscription payment.') }}</span>
            <span x-show="! paymentLocked">{{ __('Available on the Pro plan.') }}</span>
            <template x-if="upgradeUrl">
                <a
                    :href="upgradeUrl"
                    class="chat-link text-primary-600 dark:text-primary-400"
                    x-text="paymentLocked ? @js(__('View billing')) : @js(__('Upgrade'))"
                ></a>
            </template>
        </div>
    </div>
</div>
