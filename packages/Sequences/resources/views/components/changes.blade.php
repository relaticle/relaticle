@props(['changes'])

<ul {{ $attributes->class('space-y-1 wrap-anywhere text-gray-600 dark:text-gray-300') }}>
    @foreach ($changes as $change)
        <li>
            {{ $change['label'] }}
            <x-filament::icon icon="lucide-arrow-right" class="mx-1 inline size-3 text-gray-400" />
            <span class="font-medium text-gray-950 dark:text-white">{{ $change['text'] ?? __('sequences::record.cleared') }}</span>
        </li>
    @endforeach
</ul>
