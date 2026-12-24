@php($pending = $order !== [] && $unpublished)

<x-floating-bar data-change-bar wire:key="change-bar" class="z-10!" :data-quiet="! $pending" x-bind:data-quiet="!dirty && !publishing">
    <div class="sequence-change-status" role="status">
        <p class="font-medium" wire:loading wire:target="saveDraft,replaceDraft,publish,toggleEnabled">{{ __('sequences::editor.saving') }}</p>
        <div class="contents" wire:loading.remove wire:target="saveDraft,replaceDraft,publish,toggleEnabled">
            <p class="font-medium" x-cloak x-show="dirty">{{ __('sequences::editor.unsaved') }}</p>
            <p class="font-medium" x-show="!dirty">{{ match (true) {
                ! $version => __('sequences::sequences.saved'),
                $pending => __('sequences::editor.unpublished'),
                default => __('sequences::editor.published', ['number' => $version->ordinal]),
            } }}</p>
            <p class="sequence-hint max-xl:hidden" x-show="publishing">{{ $version ? __('sequences::editor.in_use', ['number' => $version->ordinal]) : __('sequences::editor.live_none_hint') }}</p>
        </div>
    </div>
    <x-slot:actions x-show="dirty || publishing">
        @if ($undo)
            <x-filament::button size="sm" color="gray" icon="lucide-undo-2" wire:click="undoMove" data-undo :title="__('sequences::editor.undo')" x-show="tab === 'steps'" x-on:mousedown.prevent>
                <span class="max-xl:sr-only">{{ __('sequences::editor.undo') }}</span>
            </x-filament::button>
        @endif
        <x-filament::button color="gray" size="sm" data-save-draft wire:click="saveDraft" wire:loading.attr="disabled"
            x-cloak x-show="dirty" x-on:mousedown.prevent x-bind:disabled="!dirty || !!$wire.conflictRevision">
            {{ __('sequences::sequences.save') }}
        </x-filament::button>
        <x-filament::button size="sm" data-publish wire:click="publish" wire:loading.attr="disabled" x-on:mousedown.prevent
            x-show="publishing" x-bind:disabled="!!$wire.conflictRevision || !publishing">
            {{ __('sequences::editor.publish_version', ['number' => ($version?->ordinal ?? 0) + 1]) }}
        </x-filament::button>
    </x-slot>
</x-floating-bar>
