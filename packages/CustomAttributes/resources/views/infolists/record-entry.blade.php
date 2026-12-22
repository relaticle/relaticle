@php
    $state = $getState();
    $records = $state['records'] ?? [];
@endphp

<x-dynamic-component :component="$getEntryWrapperView()" :entry="$entry">
    @if ($records === [])
        <span class="text-gray-400 dark:text-gray-500">{{ $getPlaceholder() }}</span>
    @else
    <x-custom-attributes::collapsing-values gap="gap-1.5">
        @foreach ($records as $record)
            @php
                $tag = $record['url'] ? 'a' : 'span';
            @endphp

            <{{ $tag }}
                @if ($record['url'])
                    href="{{ $record['url'] }}"
                    x-on:click.stop
                @endif
                x-data="{
                    name: @js($record['name']),
                    note: @js((string) $record['provenance']),
                    tip: @js((string) $record['provenance']),
                    measure() {
                        this.tip = this.$refs.text.clientWidth < this.$refs.text.scrollWidth ? [this.name, this.note].filter(Boolean).join(' · ') : this.note
                    },
                }"
                x-intersect="measure()"
                x-tooltip="{ content: tip, theme: $store.theme }"
                class="fi-record-pill shrink-0"
                data-value="{{ $record['name'] }}"
            >
                @include('custom-attributes::tables.columns.partials.record-avatar', ['record' => $record])
                <span x-ref="text" class="truncate">{{ $record['name'] }}</span>
            </{{ $tag }}>
        @endforeach
    </x-custom-attributes::collapsing-values>
    @endif
</x-dynamic-component>
