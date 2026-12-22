@use('Filament\Support\Facades\FilamentColor')
@use('Filament\Support\View\Components\ButtonComponent')
@use('Relaticle\Sequences\Data\Step')

@php($version = $sequence->publishedVersion)

<div x-ref="header" class="sticky top-0 z-20 shrink-0 max-sm:top-(--topbar-height) border-b border-gray-200/60 bg-white dark:border-white/10 dark:bg-gray-900">
    <div class="sequence-gutter @container flex min-h-(--topbar-height) flex-wrap items-center gap-x-3">
        <div class="fi-record-pane min-w-0 max-w-full @max-xs:[&_.fi-icon]:hidden!">
            <x-filament::tabs class="border-none! px-0!" :label="__('sequences::sequences.title')">
                @foreach (['steps' => 'lucide-list-ordered', 'recipients' => 'lucide-users', 'settings' => 'lucide-settings'] as $key => $icon)
                    <x-filament::tabs.item :icon="$icon" data-tab="{{ $key }}" alpine-active="tab === '{{ $key }}'"
                        x-bind:aria-current="tab === '{{ $key }}'" x-on:click="tab = '{{ $key }}'; preview = false">
                        @if ($key === 'recipients')
                            {{ __('sequences::progress.recipients') }}
                            <span class="ms-1 rounded bg-gray-100 px-1 text-xs tabular-nums dark:bg-white/10" x-text="count"></span>
                        @else
                            {{ __('sequences::editor.'.$key) }}
                        @endif
                    </x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>
        </div>

        @php($enableHint = match (true) {
            ! $version => __('sequences::editor.publish_first'),
            (bool) $conflictRevision => __('sequences::editor.conflict'),
            default => __('sequences::editor.enable_hint', ['number' => $version->ordinal]),
        })
        <div class="ms-auto flex flex-wrap items-center justify-end gap-2 max-lg:w-full max-lg:pt-1.5 max-lg:pb-2">
            <span class="me-auto min-w-0 truncate text-xs text-gray-600 dark:text-gray-300" role="status" x-bind:class="dirty && 'max-sm:sr-only'">
                <span wire:loading wire:target="saveDraft,replaceDraft,publish,toggleEnabled">{{ __('sequences::editor.saving') }}</span>
                <span wire:loading.remove wire:target="saveDraft,replaceDraft,publish,toggleEnabled">
                    <span x-cloak x-show="dirty">{{ __('sequences::editor.unsaved') }}</span>
                    <span x-show="!dirty">{{ $version ? __('sequences::editor.published', ['number' => $version->ordinal]) : __('sequences::sequences.saved') }}</span>
                    @if ($version && $unpublished)
                        <span x-show="!dirty" class="max-sm:sr-only"> · {{ __('sequences::editor.unpublished') }}</span>
                    @endif
                </span>
            </span>
            <div class="contents" x-show="tab !== 'recipients'">
                @if ($undo)
                    <x-filament::button size="sm" color="gray" icon="lucide-undo-2" wire:click="undoMove" data-undo x-on:mousedown.prevent :title="__('sequences::editor.undo')">
                        <span class="max-xl:sr-only">{{ __('sequences::editor.undo') }}</span>
                    </x-filament::button>
                @endif
                @if ($order)
                    <x-filament::button size="sm" color="gray" icon="lucide-eye" data-preview
                        x-on:click="tab = 'steps'; preview = !preview; if (!preview) resume()">
                        <span class="max-sm:sr-only" x-text="preview ? @js(__('sequences::editor.steps')) : @js(__('sequences::editor.preview'))"></span>
                    </x-filament::button>
                @endif
                <x-filament::button color="gray" size="sm" icon="lucide-save" data-save-draft wire:click="saveDraft" wire:loading.attr="disabled"
                    x-cloak x-show="dirty" x-on:mousedown.prevent x-bind:disabled="!dirty || !!$wire.conflictRevision">
                    <span class="max-sm:sr-only">{{ __('sequences::sequences.save') }}</span>
                </x-filament::button>
            </div>
            <div class="flex h-8 items-center gap-2 px-1 text-sm font-medium text-gray-700 has-disabled:opacity-60 dark:text-gray-200" title="{{ $enableHint }}">
                <x-filament::toggle :state="$sequence->enabled ? 'true' : 'false'" data-enable wire:key="enable-{{ $sequence->enabled ? 'on' : 'off' }}" wire:click="toggleEnabled"
                    wire:loading.attr="disabled" :disabled="! $version || $conflictRevision" aria-labelledby="sequence-enable-label" aria-describedby="sequence-enable-hint" />
                <span id="sequence-enable-label">{{ __('sequences::editor.enabled') }}</span>
                <span id="sequence-enable-hint" class="sr-only">{{ $enableHint }}</span>
            </div>
            <x-filament::button size="sm" data-publish wire:click="publish" wire:loading.attr="disabled" x-on:mousedown.prevent
                x-show="tab !== 'recipients' && publishing" x-bind:disabled="!!$wire.conflictRevision || !publishing">
                {{ __('sequences::editor.publish') }}
            </x-filament::button>
            @if ($version)
                <x-filament::button size="sm" color="gray" icon="lucide-user-plus" data-enroll-version="{{ $version->id }}" :title="__('sequences::enroll.heading')"
                    x-bind:class="{ '{{ implode(' ', FilamentColor::getComponentClasses(ButtonComponent::class, 'primary')) }}': (tab === 'recipients' && count === 0) || (tab === 'steps' && !publishing) }"
                    x-on:click="$dispatch('preview-sequence', { versionId: $el.dataset.enrollVersion })">
                    <span x-bind:class="tab !== 'recipients' && (publishing ? 'max-sm:sr-only' : '@max-xs:sr-only')">{{ __('sequences::progress.submit') }}</span>
                </x-filament::button>
            @endif
        </div>
    </div>

    <div role="alert" x-show="failed" x-cloak class="sequence-gutter pt-1 pb-4">
        <x-filament::callout color="danger" icon="lucide-circle-alert" :description="__('sequences::editor.failed')" />
    </div>
    @if ($conflictRevision)
        <div class="sequence-gutter max-h-72 overflow-y-auto pt-1 pb-4" role="alert">
            <x-filament::callout color="warning" icon="lucide-triangle-alert" :heading="__('sequences::editor.conflict')">
                <x-slot name="footer">
                    <details class="w-full text-gray-600 dark:text-gray-300">
                        <summary class="cursor-pointer font-medium wrap-anywhere">{{ $sequence->name }}</summary>
                        <p>{{ collect($sequence->draft->days)->map(fn (int $day): string => today()->isoWeekday($day)->isoFormat('ddd'))->join(', ') }} · {{ $sequence->draft->startsAt }} – {{ $sequence->draft->endsAt }} · {{ $sequence->draft->timezone }}</p>
                        @foreach ($sequence->draft->steps as $saved)
                            <p class="mt-1 font-medium wrap-anywhere">{{ $loop->iteration }}. {{ $saved->label() }} · {{ $saved->title }}</p>
                            <p class="wrap-anywhere">{{ Step::describeWait($saved->gap, $saved->unit) }} · {{ $saved->assigneeId ? $members->get($saved->assigneeId, __('sequences::sequences.former_member')) : __('sequences::editor.owner') }} · {{ __('sequences::editor.'.$saved->policy) }}</p>
                            <p class="whitespace-pre-wrap wrap-anywhere">{{ $saved->notes }}</p>
                        @endforeach
                    </details>
                    <x-filament::button size="sm" color="gray" wire:click="reloadDraft" x-on:click="preview = false; selected = null; detail = false; caret = null">
                        {{ __('sequences::editor.reload') }}
                    </x-filament::button>
                    <x-filament::button size="sm" data-replace wire:click="replaceDraft" x-on:mousedown.prevent>
                        {{ __('sequences::editor.replace') }}
                    </x-filament::button>
                </x-slot>
            </x-filament::callout>
        </div>
    @endif
    @foreach (collect($errors->messages())->reject(fn (array $messages, string $key): bool => in_array($key, ['revision', 'authority'], true) || str_starts_with($key, 'mailbox.'))->flatten() as $message)
        <p role="alert" class="sequence-gutter pb-2 text-danger-600 dark:text-danger-400">{{ $message }}</p>
    @endforeach
</div>
