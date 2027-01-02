@php
    $enableHint = match (true) {
        ! $version => __('sequences::editor.publish_first'),
        (bool) $conflictRevision => __('sequences::editor.conflict'),
        ! $sequence->enabled => __('sequences::editor.enable_hint', ['number' => $version->ordinal]),
        default => __('sequences::editor.enrollment_hint'),
    };
@endphp

<x-filament::dropdown placement="bottom-end" width="xs" shift size :menu="false" wire:key="live-status">
    <x-slot name="trigger">
        <button type="button" class="sequence-tool" data-live-status>
            <span class="sr-only">{{ __('sequences::sequences.status') }}:</span>
            @include('sequences::components.status', ['held' => $waiting || $triggerHeld ? [$sequence->id => true] : []])
            <x-filament::icon icon="lucide-chevron-down" />
        </button>
    </x-slot>
    <div data-live-panel role="group" aria-label="{{ __('sequences::sequences.status') }}" class="divide-y divide-gray-100 text-sm max-sm:[&>div]:px-3 dark:divide-white/10">
        <div class="px-4 py-3">
            <p class="font-medium">{{ $version ? __('sequences::editor.live_version', ['number' => $version->ordinal]) : __('sequences::editor.live_none') }}</p>
            <p class="sequence-hint mt-0.5">
                @if ($version)
                    <span x-show="differs">{{ __('sequences::editor.in_use', ['number' => $version->ordinal]) }}</span>
                    <span x-show="!differs">{{ __('sequences::editor.live_same') }}</span>
                @else
                    {{ __('sequences::editor.live_none_hint') }}
                @endif
            </p>
            @if ($version && ! $conflictRevision)
                <div x-cloak x-show="differs" x-data="{ confirming: null }" class="mt-3 pointer-coarse:[&_.fi-btn]:min-h-11" wire:key="discard-{{ $version->id }}">
                    <x-filament::button size="sm" color="gray" icon="lucide-rotate-ccw" data-discard aria-controls="confirm-draft" x-bind:hidden="confirming" x-on:click="confirming = 'draft'">
                        {{ __('sequences::editor.discard') }}
                    </x-filament::button>
                    <x-sequences::confirm-row id="draft" action="discardChanges()" focus="[data-live-status]" data-confirm-discard
                        :hint="__('sequences::editor.discard_hint', ['number' => $version->ordinal])" :label="__('sequences::editor.discard')" />
                </div>
            @endif
        </div>
        <div class="px-4 py-3" x-data="{ confirming: null }" x-effect="if (!isOpen) confirming = null">
            <div class="flex items-start gap-3">
                <div class="min-w-0 flex-1">
                    <p id="sequence-enable-label" class="font-medium">{{ __('sequences::editor.enrollment') }}</p>
                    <p id="sequence-enable-hint" class="sequence-hint mt-0.5">{{ $enableHint }}</p>
                </div>
                @if ($enrolled > 0 && ! $conflictRevision)
                    {{-- The switch stays on until the question is answered. --}}
                    <x-filament::toggle state="true" data-enable wire:key="enable-ask" aria-controls="confirm-turn-off" x-on:click.capture="$event.stopImmediatePropagation(); confirming = 'turn-off'"
                        wire:loading.attr="disabled" aria-labelledby="sequence-enable-label" aria-describedby="sequence-enable-hint" />
                @else
                    <x-filament::toggle :state="$sequence->enabled ? 'true' : 'false'" data-enable wire:key="enable-{{ $sequence->enabled ? 'on' : 'off' }}" wire:click="toggleEnabled"
                        wire:loading.attr="disabled" :disabled="! $version || $conflictRevision" aria-labelledby="sequence-enable-label" aria-describedby="sequence-enable-hint" />
                @endif
            </div>
            @if ($enrolled > 0)
                <x-sequences::stop-people id="turn-off" method="toggleEnabled" :count="$enrolled" class="[&>div]:mt-3 [&_p]:basis-full pointer-coarse:[&_:is(.fi-btn,label)]:min-h-11" focus="[data-enable]" data-confirm-turn-off
                    :hint="__('sequences::bulk.turn_off_hint')" :label="__('sequences::trigger.turn_off')" />
            @endif
        </div>
        @if ($triggerHeld)
            <div data-live-trigger class="px-4 py-3">
                <p class="font-medium">{{ __('sequences::trigger.heading') }}</p>
                <p class="mt-0.5 text-xs text-warning-700 dark:text-warning-400">{{ __('sequences::trigger.state_'.$entry['state']) }}</p>
                <x-filament::button size="sm" color="gray" class="mt-3 pointer-coarse:min-h-11" x-on:click="close(); openEntry()">
                    {{ __('sequences::trigger.edit') }}
                </x-filament::button>
            </div>
        @endif
        @if ($unattended)
            <div data-live-unattended class="px-4 py-3">
                <div>
                    <p class="font-medium">{{ __('sequences::authority.heading') }}</p>
                    <p @class(['mt-0.5 text-xs', 'text-warning-700 dark:text-warning-400' => $waiting, 'text-gray-500 dark:text-gray-400' => ! $waiting])>{{ match (true) {
                        $authority['state'] === 'draft' => __('sequences::editor.live_draft'),
                        $authority['state'] === 'tasks' => __('sequences::authority.earlier'),
                        $authority['unavailable'] === 'mailbox' => __('sequences::authority.no_mailbox'),
                        $authority['unavailable'] !== null || $authority['state'] === 'off' => __('sequences::authority.state_off'),
                        $authority['state'] !== 'active' => __('sequences::editor.live_waiting', ['number' => $version?->ordinal]),
                        $authority['unreviewed'] => __('sequences::authority.review_again'),
                        default => __('sequences::editor.live_active'),
                    } }}</p>
                </div>
                <x-filament::button size="sm" color="gray" data-live-settings class="mt-3 pointer-coarse:min-h-11" x-on:click="close(); tab = 'settings'; preview = false; $dispatch('open-setting', 'authority-heading')">
                    {{ __('sequences::authority.open_settings') }}
                </x-filament::button>
            </div>
        @endif
    </div>
</x-filament::dropdown>
