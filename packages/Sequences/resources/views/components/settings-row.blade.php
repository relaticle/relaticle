@props(['tag' => 'div'])

<{{ $tag }} {{ $attributes->class('flex min-h-12 flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-3') }}>
    {{ $slot }}
</{{ $tag }}>
