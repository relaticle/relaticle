@props(['name'])
@php($path = is_string($name) ? \Relaticle\Chat\Support\AttributeIcon::path($name) : null)
@if ($path !== null)
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true" data-attribute-icon {{ $attributes }}><path stroke-linecap="round" stroke-linejoin="round" d="{{ $path }}"></path></svg>@endif
