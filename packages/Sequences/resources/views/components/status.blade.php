@php
    $status = $sequence->status();
    [$icon, $color] = match (true) {
        $status === 'on' && isset($held[$sequence->id]) => ['lucide-circle-alert', 'warning'],
        $status === 'on' => ['lucide-circle-play', 'success'],
        $status === 'off' => ['lucide-circle-pause', 'gray'],
        $status === 'archived' => ['lucide-archive', 'gray'],
        default => ['lucide-pencil', 'primary'],
    };
@endphp

<x-filament::badge size="sm" class="shrink-0" data-sequence-status :icon="$icon" :color="$color">
    {{ $color === 'warning' ? __('sequences::editor.attention') : $sequence::labelFor($status) }}
</x-filament::badge>
