@props(['from' => null, 'to' => null])

@php
    $zone = auth()->user()->effectiveTimezone();
    $presets = collect([30, 90, 365])->mapWithKeys(static fn (int $days): array => [
        now($zone)->subDays($days - 1)->toDateString() => __('sequences::insights.last', ['days' => $days]),
    ])->prepend(__('sequences::insights.started'), '');
    $chosen = $to ? null : (string) $from;
@endphp

<x-filament::dropdown placement="bottom-start" width="xs" shift size :menu="false" :data-sheet-title="__('sequences::insights.range')" class="min-w-0" wire:key="range">
    <x-slot name="trigger" class="min-w-0">
        <x-filament::button color="gray" size="sm" data-range-filter class="max-w-full max-sm:h-11">
            <span class="flex min-w-0 items-center gap-1.5">
                <x-filament::icon icon="lucide-calendar" class="size-4 shrink-0 max-sm:hidden" />
                <span class="truncate"><x-sequences::range-label :$from :$to /></span>
                <x-filament::icon icon="lucide-chevron-down" class="size-3.5 shrink-0" />
            </span>
        </x-filament::button>
    </x-slot>
    <div data-range-panel role="group" aria-label="{{ __('sequences::insights.range') }}">
        <div class="fi-dropdown-list">
            @foreach ($presets as $day => $label)
                @php($selected = $chosen === (string) $day)
                <x-filament::dropdown.list.item role="button" tabindex="0" data-range-choice="{{ $day }}" :aria-pressed="$selected ? 'true' : 'false'"
                    x-on:click="close(); $el.closest('.fi-dropdown').querySelector('[data-range-filter]').focus(); $wire.set('to', '', false); $wire.set('from', '{{ $day }}')">
                    {{ $label }}
                    @if ($selected)
                        <x-slot name="badge"><x-filament::icon icon="lucide-check" class="fi-menu-check" /></x-slot>
                    @endif
                </x-filament::dropdown.list.item>
            @endforeach
        </div>
        {{-- A year typed digit by digit is a valid date long before it is the one meant. --}}
        <div class="grid grid-cols-2 gap-2 border-t border-gray-100 px-2 py-3 max-sm:px-3 dark:border-white/10">
            @foreach (['from' => 'max', 'to' => 'min'] as $end => $limit)
                <label class="sequence-hint min-w-0">
                    {{ __('sequences::insights.'.$end) }}
                    <input type="date" data-range-{{ $end }} x-bind:value="$wire.{{ $end }}" x-bind:{{ $limit }}="$wire.{{ $end === 'from' ? 'to' : 'from' }}"
                        x-on:input.debounce.500ms="if (! $el.value || $el.value >= '2000') $wire.set('{{ $end }}', $el.value)"
                        class="mt-1 flex h-8 w-full items-center min-w-0 rounded-lg border-0 bg-white px-2 text-sm text-gray-950 ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-600 max-sm:h-12 max-sm:text-base dark:bg-gray-900 dark:text-white dark:ring-white/15 dark:focus:ring-primary-400" />
                </label>
            @endforeach
        </div>
    </div>
</x-filament::dropdown>
