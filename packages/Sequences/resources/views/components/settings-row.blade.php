@props(['tag' => 'div', 'compact' => false])

<{{ $tag }} {{ $attributes->class([
    'flex min-h-12 flex-wrap items-center justify-between',
    'gap-x-3 gap-y-1.5 px-3 py-2 sm:px-4' => $compact,
    'gap-x-6 gap-y-3 px-4 py-3' => ! $compact,
]) }}>
    {{ $slot }}
</{{ $tag }}>
