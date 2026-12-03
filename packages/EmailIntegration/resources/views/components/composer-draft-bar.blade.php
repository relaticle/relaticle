@props(['autosaveState' => 'idle', 'title' => null])

{{-- The one control that deletes. The Draft bar's trash throws the draft away,
     unlike the window chrome's ×, which puts the draft away and keeps it. --}}
<div {{ $attributes->class(['flex shrink-0 items-center justify-between gap-2']) }}>
    <span class="flex min-w-0 items-center gap-3">
        <span class="truncate text-sm font-medium text-gray-900 dark:text-white">{{ $title ?? __('filament/emails/composer.draft') }}</span>
        <span wire:loading wire:target="autosave" class="text-xs text-gray-500 dark:text-gray-400">{{ __('filament/emails/composer.autosave.saving') }}</span>
        @if ($autosaveState === 'saved')
            <span wire:loading.remove wire:target="autosave" class="text-xs text-gray-500 dark:text-gray-400">{{ __('filament/emails/composer.autosave.saved') }}</span>
        @endif
    </span>

    <button
        type="button"
        wire:click="discard"
        x-on:click="closing = true"
        aria-label="{{ __('filament/emails/composer.actions.discard') }}"
        x-tooltip="{ content: @js(__('filament/emails/composer.actions.discard')), theme: $store.theme }"
        class="flex size-8 items-center justify-center rounded-lg text-gray-500 transition hover:bg-danger-50 hover:text-danger-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:text-gray-400 dark:hover:bg-danger-400/10 dark:hover:text-danger-400"
    >
        <x-lucide-trash-2 class="size-4" />
    </button>
</div>
