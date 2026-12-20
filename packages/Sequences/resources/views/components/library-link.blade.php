@can('update', $sequence)
    <a wire:navigate href="{{ $editorUrl($sequence) }}" data-open-sequence id="sequence-{{ $sequence->id }}" title="{{ $sequence->name }}"
        @class(['truncate font-medium', 'after:absolute after:inset-0 after:rounded-xl focus-visible:after:outline-2 focus-visible:after:outline-primary-500' => $display !== 'table', 'hover:underline' => $display === 'table'])>
        {{ $sequence->name }}
    </a>
    <button type="button" data-rename-sequence aria-label="{{ __('sequences::sequences.rename') }}" title="{{ __('sequences::sequences.rename') }}"
        wire:click="openDraft('{{ $sequence->id }}')" x-on:click="$el.focus()"
        @class(['fi-filter-ghost fi-set shrink-0 px-1!', 'absolute end-4 top-4 bg-white! sm:opacity-0 sm:group-hover:opacity-100 sm:focus-visible:opacity-100 dark:bg-gray-900!' => $display !== 'table'])>
        <x-filament::icon icon="lucide-pencil" />
    </button>
@else
    <span class="truncate" title="{{ $sequence->name }}">{{ $sequence->name }}</span>
@endcan
