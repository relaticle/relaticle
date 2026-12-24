@props(['wrap' => false])

<label class="relative max-w-full cursor-pointer has-disabled:cursor-default" {{ $attributes->only('wire:key') }}>
    <input type="checkbox" {{ $attributes->except('wire:key')->class('peer sr-only') }} />
    <span class="flex min-h-8 max-w-full items-center gap-1 rounded-md border border-gray-200 px-2 text-xs font-medium peer-checked:border-primary-300 peer-checked:bg-primary-50 peer-checked:text-primary-700 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary-500 peer-checked:[&>svg]:block dark:border-white/10 dark:peer-checked:border-primary-400 dark:peer-checked:bg-primary-500/10 dark:peer-checked:text-primary-300">
        <x-filament::icon icon="lucide-check" class="hidden size-3 shrink-0" />
        <span class="{{ $wrap ? 'wrap-anywhere py-1' : 'truncate' }}">{{ $slot }}</span>
    </span>
</label>
