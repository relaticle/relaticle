@use('Relaticle\Sequences\Models\Sequence')

@php
    $user = auth()->user();
    $edits = $user->can('update', $sequence);
    $archived = $sequence->archived_at !== null;
@endphp

@if ($edits || $user->can('create', Sequence::class))
    <x-filament::dropdown placement="bottom-end" width="w-56" shift size wire:key="menu-{{ $sequence->id }}">
        <x-slot name="trigger">
            <button type="button" data-sequence-menu class="sequence-tool sequence-tap" aria-label="{{ __('sequences::library.menu', ['name' => $sequence->name]) }}" title="{{ __('sequences::library.menu', ['name' => $sequence->name]) }}">
                <x-filament::icon icon="lucide-ellipsis" />
            </button>
        </x-slot>
        <div class="fi-dropdown-list" data-sequence-menu-panel>
            @if ($edits)
                <x-filament::dropdown.list.item icon="lucide-pencil" data-rename-sequence wire:click="openDraft('{{ $sequence->id }}')">{{ __('sequences::library.edit_details') }}</x-filament::dropdown.list.item>
            @endif
            @can('create', Sequence::class)
                <x-filament::dropdown.list.item icon="lucide-copy" data-duplicate-sequence wire:click="duplicate('{{ $sequence->id }}')">{{ __('sequences::library.duplicate') }}</x-filament::dropdown.list.item>
            @endcan
            @if ($edits)
                <x-filament::dropdown.list.item icon="lucide-users-round" data-share-sequence x-on:click="$dispatch('share-sequence', { id: '{{ $sequence->id }}' })">{{ __('sequences::library.share') }}</x-filament::dropdown.list.item>
                @if ($archived)
                    <x-filament::dropdown.list.item icon="lucide-archive-restore" data-restore-sequence wire:click="restore('{{ $sequence->id }}')">{{ __('sequences::library.restore') }}</x-filament::dropdown.list.item>
                @else
                    <x-filament::dropdown.list.item icon="lucide-archive" data-archive-sequence :aria-controls="$asked === $sequence->id ? 'confirm-archive' : null" wire:click="askArchive('{{ $sequence->id }}')">{{ __('sequences::library.archive') }}</x-filament::dropdown.list.item>
                @endif
                @if ($sequence->published_version_id === null && $user->can('delete', $sequence))
                    <x-filament::dropdown.list.item icon="lucide-trash-2" color="danger" data-delete-sequence wire:click="mountAction('delete', { sequence: '{{ $sequence->id }}' })">{{ __('sequences::library.delete') }}</x-filament::dropdown.list.item>
                @endif
            @endif
        </div>
    </x-filament::dropdown>
@endif
