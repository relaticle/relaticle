@use('Relaticle\Sequences\Actions\ChangeRuns')

@php($icons = ['paused' => 'lucide-pause', 'resumed' => 'lucide-play', 'stopped' => 'lucide-circle-stop'])
@if ($changing)
    <p wire:key="changing" wire:poll.2s="settleChange" role="status" data-changing class="sequence-gutter flex shrink-0 items-center gap-2 border-b border-gray-200 py-3 text-xs dark:border-white/10">
        <x-filament::loading-indicator class="size-4 shrink-0" />{{ trans_choice('sequences::bulk.changing.'.$changing['command'], $changing['asked'], ['count' => Number::format($changing['asked'])]) }}
    </p>
@endif
<div wire:key="change-runs" x-cloak x-show="selecting" data-change-runs class="sequence-gutter shrink-0 space-y-2 border-b border-gray-200 bg-gray-50 py-2 dark:border-white/10 dark:bg-white/5 pointer-coarse:[&_:is(.fi-btn,.fi-input)]:min-h-11"
    x-on:keydown.escape="if ($wire.asking) { $event.stopPropagation(); $wire.ask(null) }">
    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
        <label class="me-auto flex min-h-8 cursor-pointer items-center gap-2 text-xs font-medium pointer-coarse:min-h-11">
            <x-filament::input.checkbox data-tick-all wire:model.live="everyone" />
            <span data-ticked class="tabular-nums" x-text="$wire.everyone
                ? @js(__('sequences::bulk.ticked', ['count' => $everyone ? Number::format($ticked) : '…']))
                : $wire.chosen.length ? @js(__('sequences::bulk.ticked', ['count' => ':n'])).replace(':n', $wire.chosen.length) : @js(__('sequences::bulk.tick_all'))"></span>
        </label>
        <button type="button" data-select-done class="sequence-tool relative -me-1.5 pointer-coarse:after:absolute pointer-coarse:after:-inset-1" x-on:click="select(false); ($refs.list.querySelector('[data-select-people]') ?? $refs.search).focus()">{{ __('sequences::bulk.end') }}</button>
    </div>
    @if ($asking)
        <div wire:key="ask-{{ $asking }}" role="group" aria-label="{{ __('sequences::work.'.$asking) }}" data-asking="{{ $asking }}" class="space-y-2" x-init="$nextTick(() => ($el.querySelector('input') ?? $el.querySelector('button')).focus())">
            @if ($takes > 0)
                <label class="block">
                    <span class="sequence-hint mb-1 block font-medium">{{ $asking === 'resumed' ? __('sequences::bulk.resumes_on') : __('sequences::work.reason') }}</span>
                    <x-filament::input.wrapper :valid="! $errors->hasAny(['reason', 'day'])">
                        @if ($asking === 'resumed')
                            <x-filament::input type="date" data-resumes-on wire:model="resumesOn" min="{{ today(auth()->user()->effectiveTimezone())->toDateString() }}" />
                        @else
                            <x-filament::input data-change-reason wire:model="reason" maxlength="255" x-on:keydown.enter.prevent.stop="$refs.apply.click()" />
                        @endif
                    </x-filament::input.wrapper>
                </label>
                @foreach (['reason', 'day'] as $field)
                    @error($field)<p role="alert" class="text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
                @endforeach
            @endif
            @if ($takes < $ticked)
                <p class="text-xs text-gray-600 dark:text-gray-300" data-left-out>{{ $takes === 0 ? __('sequences::bulk.nobody.'.$asking) : trans_choice('sequences::bulk.left_out.'.$asking, $ticked - $takes, ['count' => Number::format($ticked - $takes)]) }}</p>
            @endif
            <div class="flex flex-wrap gap-2">
                @if ($takes > 0)
                    <x-filament::button size="sm" :color="$asking === 'stopped' ? 'danger' : 'primary'" x-ref="apply" data-apply-change wire:click="change" wire:loading.attr="disabled">
                        {{ trans_choice('sequences::bulk.apply.'.$asking, $takes, ['count' => Number::format($takes)]) }}
                    </x-filament::button>
                @endif
                <x-filament::button size="sm" color="gray" data-cancel-change wire:click="ask(null)">{{ __('sequences::sequences.cancel') }}</x-filament::button>
            </div>
        </div>
    @else
        <div wire:key="commands" role="group" aria-label="{{ __('sequences::bulk.select') }}" class="flex flex-wrap gap-2">
            @foreach (ChangeRuns::COMMANDS as $command)
                <x-filament::button size="sm" color="gray" :icon="$icons[$command]" data-ask="{{ $command }}" x-on:click="asked = '{{ $command }}'" x-bind:disabled="!$wire.everyone && !$wire.chosen.length" wire:click="ask('{{ $command }}')">{{ __('sequences::work.'.$command) }}</x-filament::button>
            @endforeach
        </div>
    @endif
</div>
