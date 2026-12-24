@php
    $label = $version ? __('sequences::editor.'.($sequence->enabled ? 'on' : 'off')).' · '.($waiting || $triggerHeld ? __('sequences::editor.attention') : __('sequences::editor.version', ['number' => $version->ordinal])) : __('sequences::sequences.draft');
    [$icon, $tone] = match (true) {
        $waiting || $triggerHeld => ['lucide-circle-alert', 'text-warning-600 dark:text-warning-400'],
        ! $version => ['lucide-pencil', 'text-gray-500 dark:text-gray-400'],
        $sequence->enabled => ['lucide-circle-play', 'text-success-600 dark:text-success-400'],
        default => ['lucide-circle-pause', 'text-gray-500 dark:text-gray-400'],
    };
    $enableHint = match (true) {
        ! $version => __('sequences::editor.publish_first'),
        (bool) $conflictRevision => __('sequences::editor.conflict'),
        ! $sequence->enabled => __('sequences::editor.enable_hint', ['number' => $version->ordinal]),
        default => __('sequences::editor.enrollment_hint'),
    };
@endphp

<x-filament::dropdown placement="bottom-end" width="xs" shift size :menu="false" wire:key="live-status">
    <x-slot name="trigger">
        <x-filament::button size="sm" color="gray" data-live-status>
            <span class="flex items-center gap-1.5">
                <x-filament::icon :icon="$icon" class="size-4 shrink-0 {{ $tone }}" />
                <span class="whitespace-nowrap"><span class="sr-only">{{ __('sequences::sequences.status') }}:</span> {{ $label }}</span>
                <x-filament::icon icon="lucide-chevron-down" class="size-3.5 shrink-0 text-gray-500 dark:text-gray-400" />
            </span>
        </x-filament::button>
    </x-slot>
    <div data-live-panel role="group" aria-label="{{ $label }}" class="divide-y divide-gray-100 text-sm dark:divide-white/10">
        <div class="px-4 py-3">
            <p class="font-medium">{{ $version ? __('sequences::editor.live_version', ['number' => $version->ordinal]) : __('sequences::editor.live_none') }}</p>
            <p class="sequence-hint mt-0.5">
                @if ($version)
                    <span x-show="publishing">{{ __('sequences::editor.live_changes') }}</span>
                    <span x-show="!publishing">{{ __('sequences::editor.live_same') }}</span>
                @else
                    {{ __('sequences::editor.live_none_hint') }}
                @endif
            </p>
        </div>
        <div class="flex items-start gap-3 px-4 py-3">
            <div class="min-w-0 flex-1">
                <p id="sequence-enable-label" class="font-medium">{{ __('sequences::editor.enrollment') }}</p>
                <p id="sequence-enable-hint" class="sequence-hint mt-0.5">{{ $enableHint }}</p>
            </div>
            <x-filament::toggle :state="$sequence->enabled ? 'true' : 'false'" data-enable wire:key="enable-{{ $sequence->enabled ? 'on' : 'off' }}" wire:click="toggleEnabled"
                wire:loading.attr="disabled" :disabled="! $version || $conflictRevision" aria-labelledby="sequence-enable-label" aria-describedby="sequence-enable-hint" />
        </div>
        @if ($triggerHeld)
            <div data-live-trigger class="px-4 py-3">
                <p class="font-medium">{{ __('sequences::trigger.heading') }}</p>
                <p class="mt-0.5 text-xs text-warning-700 dark:text-warning-400">{{ __('sequences::trigger.state_'.$entry['state']) }}</p>
                <x-filament::button size="sm" color="gray" class="mt-3" x-on:click="close(); openEntry()">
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
                <x-filament::button size="sm" color="gray" data-live-settings class="mt-3" x-on:click="close(); tab = 'settings'; preview = false; $dispatch('open-setting', 'authority-heading')">
                    {{ __('sequences::authority.open_settings') }}
                </x-filament::button>
            </div>
        @endif
    </div>
</x-filament::dropdown>
