@props(['id', 'method', 'count', 'hint', 'label', 'focus', 'arguments' => [], 'color' => 'danger'])

{{-- Confirms `method` and passes it whether to stop the open enrollments too, after `arguments`. It asks nothing when none is open. --}}
<div x-data="{ stop: false }" {{ $attributes->only('class') }}>
    <x-sequences::confirm-row :$id :$hint :$label :$focus :$color :target="$method"
        :action="$method.'('.collect($arguments)->map(fn (string $argument): string => Js::from($argument).', ')->join('').'stop)'" :attributes="$attributes->except('class')">
        @if ($count > 0)
            <label class="order-first flex basis-full items-center gap-2 text-sm">
                <x-filament::input.checkbox x-model="stop" data-stop-people />
                {{ trans_choice('sequences::editor.stop_people', $count) }}
            </label>
        @endif
    </x-sequences::confirm-row>
</div>
