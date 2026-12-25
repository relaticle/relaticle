@php($favorite = isset($favorites[$sequence->id]))
@php($label = __($favorite ? 'favorites.actions.remove' : 'favorites.actions.add'))

<button type="button" data-star-sequence class="sequence-tool sequence-tap not-hover:bg-transparent!" aria-pressed="{{ $favorite ? 'true' : 'false' }}" aria-label="{{ $label }}: {{ $sequence->name }}" title="{{ $label }}"
    wire:click="star('{{ $sequence->id }}')">
    <x-filament::icon icon="lucide-star" @class(['fill-warning-400 text-warning-500' => $favorite]) />
</button>
