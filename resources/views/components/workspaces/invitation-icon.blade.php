@props([
    'src' => null,
    'icon' => null,
    'color' => 'gray',
])

@if ($src)
    <img src="{{ $src }}" alt="" class="size-14 rounded-xl ring-1 ring-gray-200 dark:ring-gray-700">
@else
    <span @class([
        'flex size-14 items-center justify-center rounded-xl',
        'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400' => $color === 'gray',
        'bg-success-50 text-success-600 dark:bg-success-400/10 dark:text-success-400' => $color === 'success',
    ])>
        <x-filament::icon :icon="$icon" class="size-7" />
    </span>
@endif
