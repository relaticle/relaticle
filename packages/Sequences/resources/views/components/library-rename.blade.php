@can('update', $sequence)
    <button type="button" data-rename-sequence aria-label="{{ __('sequences::sequences.rename') }}: {{ $sequence->name }}" title="{{ __('sequences::sequences.rename') }}"
        wire:click="openDraft('{{ $sequence->id }}')" x-on:click="$el.focus()"
        @class(['sequence-tool sm:pointer-fine:opacity-0 sm:pointer-fine:group-hover:opacity-100 sm:pointer-fine:focus-visible:opacity-100', 'relative z-1 -me-1.5' => $display !== 'table'])>
        <x-filament::icon icon="lucide-pencil" />
    </button>
@endcan
