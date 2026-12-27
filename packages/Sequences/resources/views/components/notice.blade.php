@props(['icon'])

<p {{ $attributes->merge(['role' => 'status', 'class' => 'flex items-start gap-2 rounded-lg bg-warning-50 px-3 py-2 text-pretty text-warning-800 dark:bg-warning-400/10 dark:text-warning-300']) }}>
    <x-filament::icon :icon="$icon" class="mt-0.5 size-4 shrink-0" />{{ $slot }}
</p>
