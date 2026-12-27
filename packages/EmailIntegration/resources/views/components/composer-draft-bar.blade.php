{{-- The Draft marker and the one control that deletes. Every × on a Draft bar
     throws the draft away, including a row a previous save already wrote,
     unlike the window chrome's ×, which puts the draft away and keeps it. --}}
<div {{ $attributes->class(['flex shrink-0 items-center justify-between gap-2']) }}>
    <span class="text-sm font-medium text-primary-600 dark:text-primary-400">
        {{ __('filament/emails/composer.draft') }}
    </span>

    <button
        type="button"
        x-on:click="
            const written = $el.closest('[wire\\:id]').querySelector('.tiptap')?.textContent.trim()

            if (! written || await window.confirmDiscard()) {
                closing = true
                $wire.discard()
            }
        "
        aria-label="{{ __('filament/emails/composer.actions.discard') }}"
        x-tooltip="{ content: @js(__('filament/emails/composer.actions.discard')), theme: $store.theme }"
        class="ei-composer-tool rounded-lg p-1.5 text-gray-400 transition hover:bg-danger-50 hover:text-danger-600 dark:hover:bg-danger-400/10 dark:hover:text-danger-400"
    >
        <x-lucide-x class="h-4 w-4 max-sm:hidden" />
        <x-lucide-trash-2 class="h-4 w-4 sm:hidden" />
    </button>
</div>
