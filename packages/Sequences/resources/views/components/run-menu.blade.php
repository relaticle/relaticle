@php($labelled = $progress && ! $canSkip && ! $canContact)

<x-filament::dropdown :placement="$progress ? 'bottom-start' : 'bottom-end'" width="w-56" shift size wire:key="run-menu-{{ $enrollmentId }}">
    <x-slot name="trigger">
        <button type="button" data-run-menu @if ($labelled) data-menu-alone @endif @class(['sequence-tool h-8! min-w-8! pointer-coarse:h-11! pointer-coarse:min-w-11!', '-ms-1.5' => $labelled, '-my-1.5 -me-1.5 pointer-coarse:-my-3' => ! $progress]) aria-label="{{ __('sequences::work.menu') }}" title="{{ __('sequences::work.menu') }}">
            <x-filament::icon icon="lucide-ellipsis" /> @if ($labelled) {{ __('sequences::work.menu') }} @endif
        </button>
    </x-slot>
    <div class="fi-dropdown-list" data-run-actions>
        @if (in_array('skipped', $outcomes, true))
            <x-filament::dropdown.list.item icon="lucide-skip-forward" data-outcome="skipped" x-on:click="choose($event, 'skipped')">{{ __('sequences::work.skipped') }}</x-filament::dropdown.list.item>
        @endif
        @if ($canContact)
            <x-filament::dropdown.list.item icon="lucide-handshake" data-folded="contacted" x-bind:hidden="! folded.includes('contacted')" x-on:click="choose($event, 'contacted')">{{ __('sequences::work.contacted') }}</x-filament::dropdown.list.item>
        @endif
        @if ($canPause)
            <x-filament::dropdown.list.item icon="lucide-pause" data-folded="paused" x-bind:hidden="! folded.includes('paused')" x-on:click="choose($event, 'paused')">{{ __('sequences::work.paused') }}</x-filament::dropdown.list.item>
        @endif
        @if ($canManage && in_array($state, ['waiting', 'open', 'paused']) && ! $step->isUnattended())
            <x-filament::dropdown.list.item icon="lucide-user-round-cog" data-reassign-step x-on:click="choose($event, 'reassigned')">{{ __('sequences::work.reassigned') }}</x-filament::dropdown.list.item>
        @endif
        @if ($canManage && $address && ! $suppressed)
            <x-filament::dropdown.list.item icon="lucide-mail-x" data-opt-out x-on:click="choose($event, 'opted_out')">{{ __('sequences::work.opted_out') }}</x-filament::dropdown.list.item>
        @endif
        @if ($canStop)
            <x-filament::dropdown.list.item icon="lucide-circle-stop" color="danger" data-stop-run x-on:click="choose($event, 'stopped')">{{ __('sequences::work.stopped') }}</x-filament::dropdown.list.item>
        @endif
    </div>
</x-filament::dropdown>
