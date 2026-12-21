@props(['tag' => 'div'])

<{{ $tag }} {{ $attributes->class('flex min-h-12 flex-wrap items-center justify-between gap-x-3 gap-y-2 px-4 py-2') }}>
    {{ $slot }}
</{{ $tag }}>
