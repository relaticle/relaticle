@props(['label'])

<button
    type="button"
    @isset($label) aria-label="{{ $label }}" title="{{ $label }}" @endisset
    {{ $attributes->class('chat-icon-button') }}
>{{ $slot }}</button>
