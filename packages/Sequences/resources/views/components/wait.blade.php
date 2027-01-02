@use('Relaticle\Sequences\Data\Step')

@props(['path', 'id', 'first' => false, 'disabled' => 'false', 'live' => false])

<div @if ($first) data-first-wait @endif class="flex min-w-0 flex-wrap items-baseline justify-center gap-x-1 ps-1"
    x-data="{
        editing: false,
        get gap() { return Number(this.$wire.$get('{{ $path }}.gap') ?? 0) },
        get waits() { return this.editing || this.gap !== 0 },
        choose(unit) {
            const waits = unit !== 'now';
            this.$wire.$set('{{ $path }}.gap', waits ? this.gap || 2 : 0, false);
            this.$wire.$set('{{ $path }}.unit', waits ? unit : 'calendar', @js($live));
        },
    }">
    <label for="{{ $id }}" class="flex min-w-0 items-baseline gap-1">
        <x-filament::icon icon="lucide-clock-3" class="size-3.5 shrink-0 self-center text-gray-500 max-[22rem]:hidden dark:text-gray-400" />
        <span x-text="waits ? @js(__($first ? 'sequences::editor.first_after' : 'sequences::editor.wait')) : @js(__($first ? 'sequences::editor.first_starts' : 'sequences::editor.starts'))">{{ __($first ? 'sequences::editor.first_starts' : 'sequences::editor.wait') }}</span>
    </label>
    <span class="flex shrink-0 items-baseline gap-0.5">
        <input {{ $attributes }} type="number" id="{{ $id }}" wire:model="{{ $path }}.gap" min="0" max="365" class="sequence-number" x-cloak x-show="waits" x-bind:disabled="{{ $disabled }}"
            x-on:focus="editing = true" x-on:blur="editing = false; gap || choose('now')" @if ($live) x-on:change="gap && $wire.$commit()" @endif />
        <select aria-label="{{ __('sequences::editor.change_start') }}" class="sequence-select shrink-0 disabled:ps-0" x-bind:disabled="{{ $disabled }}"
            x-bind:value="waits ? $wire.$get('{{ $path }}.unit') : 'now'" x-on:change="choose($event.target.value)">
            <option value="now">{{ __('sequences::editor.right_away') }}</option>
            @foreach (Step::UNITS as $unit)
                <option value="{{ $unit }}" x-text="gap === 1 ? @js(trans_choice('sequences::editor.'.$unit, 1)) : @js(trans_choice('sequences::editor.'.$unit, 2))">{{ trans_choice('sequences::editor.'.$unit, 2) }}</option>
            @endforeach
        </select>
    </span>
</div>
