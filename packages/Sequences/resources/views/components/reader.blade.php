@php($starts = $enrolls && $sequence->enabled && $sequence->published_version_id)

{{-- A sequence for someone who cannot edit it, and for everyone after the plan ended. --}}
<div data-sequence-reader="{{ $sequenceId }}" x-data="{ tab: @js($enrollment || $tab === 'recipients' ? 'recipients' : 'steps'), count: null }"
    x-on:show-recipients.window="tab = 'recipients'" x-on:recipient-count="count = $event.detail"
    x-bind:class="tab === 'recipients' && 'h-[calc(100dvh-var(--topbar-height)-var(--bottom-nav-height)-env(safe-area-inset-bottom))]'"
    class="flex min-h-[calc(100dvh-var(--topbar-height)-var(--bottom-nav-height)-env(safe-area-inset-bottom))] min-w-0 flex-col text-sm text-gray-950 dark:text-white">
    <div class="sequence-gutter sticky top-0 z-20 flex min-h-(--topbar-height) shrink-0 flex-wrap items-center gap-x-3 border-b border-gray-200/60 bg-white max-sm:top-(--topbar-height) max-sm:min-h-0 dark:border-white/10 dark:bg-gray-900">
        <div class="fi-record-pane min-w-0 max-w-full max-[22rem]:[&_.fi-icon]:hidden!">
            <x-filament::tabs @class(['border-none! px-0! pt-0! [&_.fi-tabs-item]:my-2.5! [&_.fi-tabs-item.fi-active]:after:-bottom-2.5!', 'max-sm:[&_.fi-tabs-item]:my-1.5! max-sm:[&_.fi-tabs-item.fi-active]:after:-bottom-1.5!' => $starts]) :label="__('sequences::sequences.title')">
                @foreach (['steps' => 'lucide-list-ordered', 'recipients' => 'lucide-users'] as $key => $icon)
                    <x-filament::tabs.item :icon="$icon" data-tab="{{ $key }}" alpine-active="tab === '{{ $key }}'" x-bind:aria-current="tab === '{{ $key }}'" x-on:click="tab = '{{ $key }}'">
                        {{ __('sequences::progress.'.$key) }}
                        @if ($key === 'recipients')
                            <span class="ms-1 rounded bg-gray-100 px-1 text-xs tabular-nums dark:bg-white/10" x-text="count"></span>
                        @endif
                    </x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>
        </div>
        <div @class(['ms-auto flex items-center gap-2 py-2', 'max-sm:w-full max-sm:justify-between' => $starts])>
            @include('sequences::components.status')
            @if ($starts)
                <x-filament::button size="sm" icon="lucide-user-plus" data-enroll-version="{{ $sequence->published_version_id }}" :title="__('sequences::enroll.heading')"
                    x-on:click="$dispatch('preview-sequence', { versionId: $el.dataset.enrollVersion })">
                    {{ __('sequences::progress.submit') }}
                </x-filament::button>
            @endif
        </div>
    </div>

    <div x-show="tab === 'steps'" class="sequence-gutter flex-1 bg-gray-50/70 pt-6 pb-10 dark:bg-black/10">
        <div class="mx-auto grid max-w-3xl grid-cols-[minmax(0,1fr)] gap-4">
            @if ($ended)
                @include('sequences::components.ended')
            @else
                <p data-read-only class="flex items-start gap-2 text-gray-600 dark:text-gray-300">
                    <x-filament::icon icon="lucide-eye" class="mt-0.5 size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                    {{ __('sequences::library.'.($enrolls ? 'enroll_only' : 'view_only')) }}
                </p>
            @endif
            @if ($sequence->description)
                <p class="whitespace-pre-line wrap-anywhere">{{ $sequence->description }}</p>
            @endif
            @include('sequences::components.reader-steps')
        </div>
    </div>

    <div x-cloak x-show="tab === 'recipients'" class="flex min-h-0 flex-1 flex-col">
        @if ($ended)
            {{-- A phone keeps its height for the people, so only the heading stays here. The Steps tab has the whole notice. --}}
            <div class="sequence-gutter shrink-0 pt-4 pb-2 max-sm:pt-2 max-sm:pb-1 max-sm:[&_.fi-callout-description]:hidden max-sm:[&_.fi-callout-footer]:hidden max-sm:[&_.fi-callout]:py-2">
                @include('sequences::components.ended')
            </div>
        @endif
        <div class="min-h-0 flex-1">
            <livewire:sequences.recipients :sequence-id="$sequenceId" :enrollment="$enrollment" />
        </div>
    </div>
</div>
