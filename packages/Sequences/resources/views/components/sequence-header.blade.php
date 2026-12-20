@php($version = $sequence->publishedVersion)

<div x-ref="header" class="sticky top-0 z-20 shrink-0 max-sm:top-(--topbar-height) border-b border-gray-200/60 bg-white dark:border-white/10 dark:bg-gray-900">
    <div class="flex min-h-(--topbar-height) flex-wrap items-center gap-x-3 px-3 lg:px-6">
        <div class="fi-record-pane min-w-0 max-w-full">
            <x-filament::tabs class="border-none! px-0!" :label="__('sequences::sequences.title')">
                @foreach (['steps' => 'lucide-send-horizontal', 'recipients' => 'lucide-users', 'settings' => 'lucide-settings'] as $key => $icon)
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

        <div class="ms-auto flex flex-wrap items-center justify-end gap-2 max-lg:order-last max-lg:w-full max-lg:pb-2">
            <span class="me-auto text-xs text-gray-500 dark:text-gray-400" role="status">
                <span wire:loading wire:target="saveDraft,replaceDraft,publish,toggleEnabled">{{ __('sequences::editor.saving') }}</span>
                <span wire:loading.remove wire:target="saveDraft,replaceDraft,publish,toggleEnabled">
                    <span x-cloak x-show="dirty">{{ __('sequences::editor.unsaved') }}</span>
                    <span x-show="!dirty">{{ $version ? __('sequences::editor.published', ['number' => $version->ordinal]) : __('sequences::sequences.saved') }}</span>
                    @if ($version && $sequence->hasUnpublishedChanges())
                        <span x-show="!dirty" class="font-medium"> · {{ __('sequences::editor.unpublished') }}</span>
                    @endif
                </span>
            </span>
            <div class="contents" x-show="tab !== 'recipients'">
                @if ($undo)
                    <x-filament::button size="sm" color="gray" icon="lucide-undo-2" wire:click="undoMove" data-undo x-on:mousedown.prevent>
                        {{ __('sequences::editor.undo') }}
                    </x-filament::button>
                @endif
                @if ($order)
                    <x-filament::button size="sm" color="gray" icon="lucide-eye" data-preview x-bind:aria-pressed="preview"
                        x-on:click="tab = 'steps'; preview = !preview; if (!preview) resume()">
                        <span x-text="preview ? @js(__('sequences::editor.steps')) : @js(__('sequences::editor.preview'))"></span>
                    </x-filament::button>
                @endif
                <x-filament::button color="gray" size="sm" data-save-draft wire:click="saveDraft" wire:loading.attr="disabled"
                    x-on:mousedown.prevent x-bind:disabled="!dirty || !!$wire.conflictRevision">
                    {{ __('sequences::sequences.save') }}
                </x-filament::button>
                <x-filament::button size="sm" data-publish wire:click="publish" wire:loading.attr="disabled" x-on:mousedown.prevent
                    :data-current="$sequence->hasUnpublishedChanges() ? 'no' : 'yes'"
                    x-bind:disabled="!!$wire.conflictRevision || (!dirty && $el.dataset.current === 'yes') || !$wire.order.length">
                    {{ __('sequences::editor.publish') }}
                </x-filament::button>
            </div>
            @if ($version)
                <x-filament::button size="sm" icon="lucide-user-plus" data-enroll-version="{{ $version->id }}"
                    x-on:click="$dispatch('preview-sequence', { versionId: $el.dataset.enrollVersion })">
                    {{ __('sequences::enroll.heading') }}
                </x-filament::button>
            @endif
        </div>

        <button type="button" role="switch" aria-checked="{{ $sequence->enabled ? 'true' : 'false' }}" data-enable wire:click="toggleEnabled"
            wire:loading.attr="disabled" @disabled(! $version || $conflictRevision) class="fi-filter-ghost fi-set max-lg:ms-auto disabled:cursor-not-allowed disabled:opacity-60"
            title="{{ $version ? __('sequences::editor.enable_hint', ['number' => $version->ordinal]) : __('sequences::editor.publish_first') }}">
            <span @class(['flex h-4 w-6 items-center rounded-full px-0.5', 'justify-end bg-primary-600' => $sequence->enabled, 'bg-gray-300 dark:bg-gray-600' => ! $sequence->enabled])>
                <span class="size-3 rounded-full bg-white shadow-xs"></span>
            </span>
            {{ __('sequences::editor.enable') }}
        </button>
    </div>

    <p role="alert" x-show="failed" x-cloak class="px-4 py-2 text-danger-600 dark:text-danger-400">{{ __('sequences::editor.failed') }}</p>
    @if ($conflictRevision)
        <div class="max-h-56 space-y-2 overflow-y-auto border-t border-gray-200 px-4 py-3 dark:border-white/10" role="alert">
            <p>{{ __('sequences::editor.conflict') }}</p>
            <details class="text-gray-600 dark:text-gray-300">
                <summary class="cursor-pointer font-medium wrap-anywhere">{{ $sequence->name }}</summary>
                <p>{{ collect($sequence->draft->days)->map(fn (int $day): string => today()->isoWeekday($day)->isoFormat('ddd'))->join(', ') }} · {{ $sequence->draft->startsAt }} – {{ $sequence->draft->endsAt }} · {{ $sequence->draft->timezone }}</p>
                @foreach ($sequence->draft->steps as $saved)
                    <p class="mt-1 font-medium wrap-anywhere">{{ $loop->iteration }}. {{ $saved->label() }} · {{ $saved->title }}</p>
                    <p class="wrap-anywhere">{{ $saved->gap }} {{ __('sequences::editor.'.$saved->unit) }} · {{ $saved->assigneeId ? $members->get($saved->assigneeId, __('sequences::sequences.former_member')) : __('sequences::editor.owner') }} · {{ __('sequences::editor.'.$saved->policy) }}</p>
                    <p class="whitespace-pre-wrap wrap-anywhere">{{ $saved->notes }}</p>
                @endforeach
            </details>
            <div class="flex flex-wrap gap-2">
                <x-filament::button size="sm" color="gray" wire:click="reloadDraft" x-on:click="preview = false; selected = null; detail = false; caret = null">
                    {{ __('sequences::editor.reload') }}
                </x-filament::button>
                <x-filament::button size="sm" data-replace wire:click="replaceDraft" x-on:mousedown.prevent>
                    {{ __('sequences::editor.replace') }}
                </x-filament::button>
            </div>
        </div>
    @endif
    @foreach (collect($errors->messages())->reject(fn (array $messages, string $key): bool => in_array($key, ['revision', 'authority'], true) || str_starts_with($key, 'mailbox.'))->flatten() as $message)
        <p role="alert" class="px-4 py-1 text-danger-600 dark:text-danger-400">{{ $message }}</p>
    @endforeach
</div>
