<div @if ($token !== null) wire:poll.1500ms="check" @endif class="shrink-0" @if ($available) data-rela-draft @endif>
    @if ($drafted)
        <p class="flex items-center gap-2 px-4 py-1.5 text-xs text-gray-500 sm:px-6 dark:text-gray-400">
            <x-lucide-sparkles class="size-3.5 text-primary-500" aria-hidden="true" />
            {{ __('filament/emails/composer.rela.done') }}
        </p>
    @endif
    @if ($available)
        <div
            wire:ignore.self
            x-data="{
                open: @js($token !== null || $errors->has('instruction')),
                close() {
                    this.open = false
                    this.$nextTick(() => document.querySelector(@js('[aria-controls="rela-draft-'.$composerId.'"]'))?.focus())
                },
            }"
            x-effect="$dispatch('rela:open-changed', { composerId: @js($composerId), open })"
            x-on:rela:focus.window="if ($event.detail.composerId === @js($composerId)) { open = true; $nextTick(() => $refs.instruction.focus()) }"
            x-on:rela:toggle.window="if ($event.detail.composerId === @js($composerId)) { open = ! open; open && $nextTick(() => $refs.instruction.focus()) }"
            x-show="open"
            x-cloak
            id="rela-draft-{{ $composerId }}"
            class="border-b border-gray-100 px-4 py-2 sm:px-6 dark:border-white/5"
        >
            <div class="flex items-center gap-2">
                <x-lucide-sparkles class="size-4 shrink-0 text-primary-500" aria-hidden="true" />
                <input
                    x-ref="instruction"
                    wire:model="instruction"
                    wire:keydown.enter="request"
                    x-on:keydown.escape.stop="close()"
                    maxlength="2000"
                    @disabled($token !== null)
                    aria-label="{{ __('filament/emails/composer.rela.instruction') }}"
                    placeholder="{{ __('filament/emails/composer.rela.instruction') }}"
                    class="h-9 min-w-0 flex-1 rounded-lg border-0 bg-gray-50 px-3 text-sm text-gray-900 placeholder:text-gray-400 focus:ring-2 focus:ring-primary-500 dark:bg-white/5 dark:text-white"
                />
                <x-filament::button size="sm" wire:click="request" :disabled="$token !== null">{{ __('filament/emails/composer.rela.write') }}</x-filament::button>
                <button
                    type="button"
                    x-on:click="close()"
                    aria-label="{{ __('filament/emails/composer.rela.close') }}"
                    class="flex size-8 shrink-0 items-center justify-center rounded-lg text-gray-500 transition dark:text-gray-400 hover:bg-gray-100 hover:text-gray-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:hover:bg-white/10 dark:hover:text-gray-200"
                >
                    <x-lucide-x class="size-4" />
                </button>
            </div>
            @error('instruction') <p class="pt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p> @enderror
        </div>
        @if ($state !== 'idle')
            <p role="status" class="px-4 py-1.5 text-xs text-gray-500 sm:px-6 dark:text-gray-400">{{ __('filament/emails/composer.rela.'.$state) }}</p>
        @endif
    @endif
</div>
