@props(['id', 'action', 'hint', 'label', 'focus', 'color' => 'danger', 'target' => null])

{{-- Its opener sets the parent's `confirming` to this id and names this row in `aria-controls`. --}}
<div id="confirm-{{ $id }}" hidden x-bind:hidden="confirming !== '{{ $id }}'" {{ $attributes->only('class')->class('flex flex-wrap items-center justify-end gap-2') }}
    x-data="{
        init() {
            this.$watch('confirming', id => id === '{{ $id }}' && this.$nextTick(() => this.$refs.confirm.focus()));
        },
        cancel() {
            this.confirming = null;
            this.$nextTick(() => document.querySelector(`[aria-controls='confirm-{{ $id }}']`).focus());
        },
        done() {
            this.confirming = null;
            document.querySelector('{{ $focus }}').focus();
        },
    }"
    x-on:keydown.escape.stop.prevent="cancel()">
    <p class="min-w-0 flex-1 basis-56 text-xs">{{ $hint }}</p>
    {{ $slot }}
    <div class="flex flex-wrap items-center justify-end gap-2">
        <x-filament::button size="sm" color="gray" x-on:click="cancel()">{{ __('sequences::sequences.cancel') }}</x-filament::button>
        <x-filament::button size="sm" :color="$color" x-ref="confirm" :attributes="$attributes->except('class')" wire:target="{{ $target ?? $action }}" wire:loading.attr="disabled"
            x-on:click="$wire.{{ $action }}.then(() => done(), () => {})">
            {{ $label }}
        </x-filament::button>
    </div>
</div>
