@php
    use Filament\Support\Enums\TextSize;

    $items = array_values(array_filter((array) $getState(), fn (mixed $item): bool => filled($item)));
@endphp

<x-dynamic-component :component="$getEntryWrapperView()" :entry="$entry">
    @if ($items === [])
        <p class="fi-in-placeholder">{{ $getPlaceholder() }}</p>
    @else
        <x-custom-attributes::collapsing-values gap="gap-1.5" :attributes="$getExtraAttributeBag()">
            @foreach ($items as $item)
                @php
                    $size = $getSize($item);
                @endphp

                <x-filament::badge
                    :color="$getColor($item)"
                    :size="$size instanceof TextSize ? $size->value : $size"
                    class="shrink-0"
                    data-value="{{ $item }}"
                >
                    {{ $item }}
                </x-filament::badge>
            @endforeach
        </x-custom-attributes::collapsing-values>
    @endif
</x-dynamic-component>
