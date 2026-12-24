@php
    [$icon, $color, $label] = match (true) {
        $sequence->enabled && isset($held[$sequence->id]) => ['lucide-circle-alert', 'warning', 'attention'],
        $sequence->enabled => ['lucide-circle-play', 'success', 'on'],
        $sequence->published_version_id !== null => ['lucide-circle-pause', 'gray', 'off'],
        default => ['lucide-pencil', 'primary', null],
    };
@endphp

<x-filament::badge size="sm" class="shrink-0" data-sequence-status :icon="$icon" :color="$color">
    {{ __($label ? "sequences::editor.$label" : 'sequences::sequences.draft') }}
</x-filament::badge>
