@props(['tone' => 'warning', 'icon' => true])

<div {{ $attributes->class(['chat-notice', 'chat-notice-'.$tone]) }}>
    @if ($icon)
        <x-lucide-triangle-exclamation-point aria-hidden="true" />
    @endif
    {{ $slot }}
</div>
