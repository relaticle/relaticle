@php
    $state = $getState();
    $records = $state['records'] ?? [];
@endphp

<x-dynamic-component :component="$getEntryWrapperView()" :entry="$entry">
    <div class="flex min-w-0 flex-wrap gap-1.5">
        @forelse ($records as $record)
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
                        const text = this.$root.querySelector('.truncate')

                        this.tip = text.clientWidth < text.scrollWidth ? [this.name, this.note].filter(Boolean).join(' · ') : this.note
                    },
                }"
                x-intersect="measure()"
                x-tooltip="{ content: tip, theme: $store.theme }"
                class="fi-record-pill"
            >
                @include('custom-attributes::tables.columns.partials.record-avatar', ['record' => $record])
                <span class="truncate">{{ $record['name'] }}</span>
            </{{ $tag }}>
        @empty
            <span class="text-gray-400 dark:text-gray-500">{{ $getPlaceholder() }}</span>
        @endforelse
    </div>
</x-dynamic-component>
