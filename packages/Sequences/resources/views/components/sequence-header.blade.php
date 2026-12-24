@use('Filament\Support\Facades\FilamentColor')
@use('Filament\Support\View\Components\ButtonComponent')
@use('Relaticle\Sequences\Data\Step')

<div x-ref="header" class="sticky top-0 z-20 shrink-0 max-sm:top-(--topbar-height) border-b border-gray-200/60 bg-white dark:border-white/10 dark:bg-gray-900">
    <div class="sequence-gutter @container flex min-h-(--topbar-height) flex-wrap items-center gap-x-3">
        <div class="fi-record-pane min-w-0 max-w-full @max-xs:[&_.fi-icon]:hidden!">
            <x-filament::tabs class="border-none! px-0! pt-0!" :label="__('sequences::sequences.title')">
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

        <div class="ms-auto flex items-center gap-1.5 py-2 @max-md:w-full @max-md:[&>:first-child]:me-auto">
            @include('sequences::components.live-status')
            @if ($order)
                <x-filament::button size="sm" color="gray" icon="lucide-eye" data-preview x-show="tab !== 'recipients'"
                    x-on:click="tab = 'steps'; preview = !preview; if (!preview) resume()">
                    <span x-bind:class="preview || 'max-sm:sr-only'" x-text="preview ? @js(__('sequences::editor.exit_preview')) : @js(__('sequences::editor.preview'))"></span>
                </x-filament::button>
            @endif
            @if ($version)
                <x-filament::button size="sm" color="gray" icon="lucide-user-plus" data-enroll-version="{{ $version->id }}" :title="__('sequences::enroll.heading')"
                    x-bind:class="{ '{{ implode(' ', FilamentColor::getComponentClasses(ButtonComponent::class, 'primary')) }}': {{ $sequence->enabled ? 'true' : 'false' }} && !publishing && (tab === 'steps' || (tab === 'recipients' && count === 0)) }"
                    x-on:click="$dispatch('preview-sequence', { versionId: $el.dataset.enrollVersion })">
                    <span class="@max-xs:sr-only">{{ __('sequences::progress.submit') }}</span>
                </x-filament::button>
            @endif
        </div>
    </div>

    <div role="alert" x-show="failed" x-cloak class="sequence-gutter py-3">
        <x-filament::callout color="danger" icon="lucide-circle-alert" :description="__('sequences::editor.failed')" />
    </div>
    @if ($conflictRevision)
        <div class="sequence-gutter max-h-72 overflow-y-auto py-3" role="alert">
            <x-filament::callout color="warning" icon="lucide-triangle-alert" :heading="__('sequences::editor.conflict')" :description="__('sequences::editor.conflict_hint')">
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
    @php($refusals = collect($errors->messages())->reject(fn (array $messages, string $key): bool => in_array($key, ['revision', 'authority'], true) || str_starts_with($key, 'mailbox.'))->flatten()->unique())
    @if ($refusals->isNotEmpty())
        <div role="alert" data-refusals class="sequence-gutter max-h-48 overflow-y-auto py-3">
            <x-filament::callout color="danger" icon="lucide-circle-alert">
                <x-slot name="description">
                    @foreach ($refusals as $message)
                        <p class="wrap-anywhere">{{ $message }}</p>
                    @endforeach
                </x-slot>
            </x-filament::callout>
        </div>
    @endif
</div>
