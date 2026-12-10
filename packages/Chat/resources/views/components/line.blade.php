@props(['tag' => 'div'])

<{{ $tag }}
    @if ($tag === 'button' && ! $attributes->has('type')) type="button" @endif
    {{ $attributes->class('chat-line') }}
>{{ $slot }}</{{ $tag }}>
