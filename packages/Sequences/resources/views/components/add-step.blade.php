@use('Relaticle\Sequences\Data\Step')

<x-filament::dropdown placement="bottom" width="w-52" shift size>
    <x-slot name="trigger">
        @if ($append)
            <button type="button" data-add-step class="fi-filter-ghost bg-white shadow-xs dark:bg-gray-900">
                <x-filament::icon icon="lucide-square-plus" /> {{ __('sequences::editor.add') }}
            </button>
        @else
            <button type="button" data-insert-step class="fi-filter-ghost fi-set size-7 justify-center px-0!" aria-label="{{ __('sequences::editor.insert') }}">
                <x-filament::icon icon="lucide-plus" />
            </button>
        @endif
    </x-slot>
    <div class="fi-dropdown-list" data-step-picker>
        @foreach (Step::ICONS as $kind => $icon)
            <x-filament::dropdown.list.item :icon="$icon" wire:click="addStep('{{ $kind }}', {{ $position }})" data-kind="{{ $kind }}">
                {{ __('sequences::editor.'.$kind.'_reminder') }}
            </x-filament::dropdown.list.item>
        @endforeach
    </div>
</x-filament::dropdown>
