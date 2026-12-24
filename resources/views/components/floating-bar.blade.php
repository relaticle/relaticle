@props(['actions' => null])

<div {{ $attributes->class('fi-floating-bar') }}>
    {{ $slot }}

    @if ($actions?->hasActualContent())
        <div {{ $actions->attributes->class('fi-floating-bar-actions') }}>
            {{ $actions }}
        </div>
    @endif
</div>
