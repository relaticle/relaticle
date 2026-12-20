@props(['variant' => 'quiet', 'tag' => 'button'])

<{{ $tag }}
    @if ($tag === 'button' && ! $attributes->has('type')) type="button" @endif
    {{ $attributes->class([
        'chat-button',
        'chat-button-primary' => $variant === 'primary',
        'chat-button-secondary' => $variant === 'secondary',
        'chat-button-danger' => $variant === 'danger',
    ]) }}
>{{ $slot }}</{{ $tag }}>
