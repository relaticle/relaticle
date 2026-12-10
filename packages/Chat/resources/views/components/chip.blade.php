@props(['tag' => 'span'])

<{{ $tag }} {{ $attributes->class('chat-chip') }}>{{ $slot }}</{{ $tag }}>
