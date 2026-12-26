@use('Filament\Support\Facades\FilamentColor')
@use('Filament\Support\View\Components\ButtonComponent')
@use('Relaticle\Sequences\Data\Step')

@php
    // Purple while the open tab has no decision of its own.
    $lead = implode(' ', FilamentColor::getComponentClasses(ButtonComponent::class, 'primary'));
    $leads = "tab === 'recipients' ? count === 0 : ".($waiting ? "tab === 'steps'" : 'true');
@endphp

<div x-ref="header" class="sticky top-0 z-20 shrink-0 max-sm:top-(--topbar-height) border-b border-gray-200/60 bg-white dark:border-white/10 dark:bg-gray-900">
    <div class="sequence-gutter @container flex min-h-(--topbar-height) flex-wrap items-center gap-x-3">
        <div class="fi-record-pane min-w-0 max-w-full @max-xs:[&_.fi-icon]:hidden!">
            <x-filament::tabs class="border-none! px-0! pt-0! [&_.fi-tabs-item]:my-2.5! [&_.fi-tabs-item.fi-active]:after:-bottom-2.5! @max-md:[&_.fi-tabs-item]:my-1.5! @max-md:[&_.fi-tabs-item.fi-active]:after:-bottom-1.5!" :label="__('sequences::sequences.title')">
                @foreach (['steps' => 'lucide-list-ordered', 'recipients' => 'lucide-users', 'settings' => 'lucide-settings'] as $key => $icon)
                    <x-filament::tabs.item :icon="$icon" data-tab="{{ $key }}" alpine-active="tab === '{{ $key }}'"
                        x-bind:aria-current="tab === '{{ $key }}'" x-on:click="tab = '{{ $key }}'; preview = false">
                        @if ($key === 'recipients')
                            {{ __('sequences::progress.recipients') }}
                            <span class="ms-1 rounded bg-gray-100 px-1 text-xs tabular-nums dark:bg-white/10" x-text="count"></span>
                        @else
                            {{ __('sequences::editor.'.$key) }}
                            @if ($key === 'settings' ? $attention : $triggerHeld)
                                <x-filament::icon icon="lucide-circle-alert" data-tab-attention="{{ $key }}" class="ms-1 inline size-3.5 text-warning-600 dark:text-warning-400" />
                                <span class="sr-only">{{ __('sequences::editor.attention') }}</span>
                            @endif
                        @endif
                    </x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>
        </div>

        <div class="ms-auto flex items-center gap-1.5 py-2 @max-md:w-full @max-md:flex-wrap">
            <p role="status" x-bind:data-save-state="state" @class(['me-1 @max-md:sr-only', 'sr-only' => $order === [] || ! $unpublished])
                x-bind:class="{
                    'sr-only': state === 'conflict' || state === 'saved' && !publishing && !announced,
                    'sequence-hint whitespace-nowrap @max-md:sr-only': ['saving', 'saved'].includes(state),
                    'sequence-save-problem': ['refused', 'failed'].includes(state),
                }">
                <span x-cloak x-show="state === 'saving'" aria-hidden="true">{{ __('sequences::editor.saving') }}</span>
                <span x-show="state === 'saved'">{{ match (true) {
                    ! $version => __('sequences::sequences.saved'),
                    $order !== [] && $unpublished => __('sequences::editor.saved_draft'),
                    default => __('sequences::editor.published', ['number' => $version->ordinal]),
                } }}</span>
                <span x-cloak x-show="state === 'refused'" x-text="@js(__('sequences::editor.not_saved')).replace(':reason', () => $wire.refusal)"></span>
                <span x-cloak x-show="state === 'failed'">{{ __('sequences::editor.save_failed') }}
                    <button type="button" class="underline" data-retry-save x-on:click="save()" x-on:mousedown.prevent>{{ __('sequences::editor.retry') }}</button>
                </span>
            </p>
            <div class="@max-md:me-auto">
                @include('sequences::components.live-status')
            </div>
            @if ($order)
                <x-filament::button size="sm" color="gray" icon="lucide-eye" data-preview wire:target="preview" x-show="tab !== 'recipients'"
                    x-on:click="tab = 'steps'; preview = !preview; if (!preview) resume()">
                    <span x-bind:class="preview || '@max-md:sr-only'" x-text="preview ? @js(__('sequences::editor.exit_preview')) : @js(__('sequences::editor.preview'))"></span>
                </x-filament::button>
            @endif
            @unless ($conflictRevision)
                <div class="contents" x-bind:class="preview && '@max-md:hidden'" wire:key="next-actions">
                    @if ($undo)
                        <x-filament::button size="sm" color="gray" icon="lucide-undo-2" wire:click="undoMove" data-undo :title="__('sequences::editor.undo')" x-show="tab === 'steps'" x-on:mousedown.prevent>
                            <span class="sr-only">{{ __('sequences::editor.undo') }}</span>
                        </x-filament::button>
                    @endif
                    <x-filament::button size="sm" data-publish wire:click="publish" wire:loading.attr="disabled" x-cloak x-show="pending" x-on:mousedown.prevent>
                        {{ __('sequences::editor.publish') }}
                    </x-filament::button>
                    @if ($version && $sequence->enabled)
                        <x-filament::button size="sm" color="gray" icon="lucide-user-plus" wire:key="enroll" data-next data-enroll-version="{{ $version->id }}" :title="__('sequences::enroll.heading')"
                            x-cloak x-show="!pending" x-bind:class="{ '{{ $lead }}': {{ $leads }} }"
                            x-on:click="$dispatch('preview-sequence', { versionId: $el.dataset.enrollVersion })">
                            {{ __('sequences::progress.submit') }}
                        </x-filament::button>
                    @elseif ($version)
                        <x-filament::button size="sm" color="gray" icon="lucide-play" wire:key="turn-on" data-next data-turn-on :title="__('sequences::editor.enable_hint', ['number' => $version->ordinal])"
                            x-cloak x-show="!pending" x-bind:class="{ '{{ $lead }}': {{ $leads }} }"
                            wire:click="toggleEnabled" wire:loading.attr="disabled">
                            {{ __('sequences::trigger.turn_on') }}
                        </x-filament::button>
                    @endif
                </div>
            @endunless
        </div>
    </div>

    @if ($conflictRevision)
        <div class="sequence-gutter max-h-72 overflow-y-auto py-3 outline-none" role="alert" data-conflict tabindex="-1">
            <x-filament::callout color="warning" icon="lucide-triangle-alert" :heading="__('sequences::editor.conflict')" :description="__('sequences::editor.conflict_hint')">
                <x-slot name="footer">
                    <details class="w-full text-gray-600 dark:text-gray-300">
                        <summary class="cursor-pointer font-medium wrap-anywhere">{{ $sequence->name }}</summary>
                        <p>{{ collect($sequence->draft->days)->map(fn (int $day): string => today()->isoWeekday($day)->isoFormat('ddd'))->join(', ') }} · {{ $sequence->draft->startsAt }} – {{ $sequence->draft->endsAt }} · {{ $sequence->draft->timezone }}</p>
                        @foreach ($sequence->draft->steps as $saved)
                            <p class="mt-1 font-medium wrap-anywhere">{{ $loop->iteration }}. {{ $saved->label() }} · {{ $saved->title }}</p>
                            <p class="wrap-anywhere">{{ Step::describeWait($saved->gap, $saved->unit) }} · {{ $saved->assigneeId ? $members->get($saved->assigneeId, __('sequences::sequences.former_member')) : __('sequences::editor.owner') }} · {{ Step::describePolicy($saved->policy, $saved->mode, $sequence->draft->steps[$loop->index + 1]->mode ?? null) }}</p>
                            <p class="whitespace-pre-wrap wrap-anywhere">{{ $saved->notes }}</p>
                        @endforeach
                    </details>
                    <x-filament::button size="sm" color="gray" wire:click="reloadDraft">
                        {{ __('sequences::editor.reload') }}
                    </x-filament::button>
                    <x-filament::button size="sm" data-replace wire:click="replaceDraft" x-on:mousedown.prevent>
                        {{ __('sequences::editor.replace') }}
                    </x-filament::button>
                </x-slot>
            </x-filament::callout>
        </div>
    @endif
</div>
