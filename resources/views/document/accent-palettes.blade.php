@props(['accents'])

{{--
    The brand ramp is in the `@theme` block of resources/css/theme.css. The attribute
    selector outranks its `:root` defaults.
--}}
<style>
    @foreach($accents as $accent)
        @php($ramp = \Filament\Support\Colors\Color::hex($accent->value))
        html[data-accent="{{ $accent->name }}"] {
            @foreach($ramp as $shade => $value)
                --color-primary-{{ $shade }}: {{ $value }};
            @endforeach
            --color-primary: {{ $ramp[600] }};
        }
    @endforeach
</style>
