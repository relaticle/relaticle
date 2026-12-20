<div x-cloak x-show="tab === 'settings'" class="mx-auto max-w-3xl px-4 py-8 sm:px-6 sm:py-16">
    <h2 class="mb-4 text-base font-semibold">{{ __('sequences::editor.schedule') }}</h2>
    <div class="divide-y divide-gray-100 rounded-2xl border border-gray-200 text-gray-600 dark:divide-white/10 dark:border-white/10 dark:text-gray-300">
        <div class="flex min-h-12 flex-wrap items-center justify-between gap-2 px-4 py-2">
            <span>{{ __('sequences::editor.days') }}</span>
            <div class="flex gap-1">
                @foreach (range(1, 7) as $day)
                    @php($date = today()->isoWeekday($day))
                    <label class="cursor-pointer" title="{{ $date->isoFormat('dddd') }}">
                        <input type="checkbox" value="{{ $day }}" wire:model.number="settings.days" class="peer sr-only" aria-label="{{ $date->isoFormat('dddd') }}" />
                        <span class="grid h-8 min-w-8 place-items-center rounded-md border border-gray-200 px-1 text-xs font-medium peer-checked:border-primary-300 peer-checked:bg-primary-50 peer-checked:text-primary-700 peer-focus-visible:outline-2 dark:border-white/10 dark:peer-checked:border-primary-400 dark:peer-checked:bg-primary-500/10 dark:peer-checked:text-primary-300">{{ $date->isoFormat('dd') }}</span>
                    </label>
                @endforeach
            </div>
        </div>
        <div class="flex min-h-12 flex-wrap items-center justify-between gap-2 px-4 py-2">
            <span>{{ __('sequences::editor.hours') }}</span>
            <div class="flex flex-wrap items-center gap-2">
                @foreach (['starts_at', 'ends_at'] as $field)
                    @if ($loop->last)<span>–</span>@endif
                    <input type="time" wire:model="settings.{{ $field }}" aria-label="{{ __('sequences::editor.'.$field) }}"
                        class="h-8 rounded-lg border-gray-200 bg-transparent px-2 py-0 text-sm text-gray-950 dark:border-white/10 dark:text-white" />
                @endforeach
            </div>
        </div>
        <label class="flex min-h-12 flex-wrap items-center justify-between gap-2 px-4 py-2">
            {{ __('sequences::editor.timezone') }}
            <select wire:model="settings.timezone" id="sequence-timezone" class="h-8 max-w-full truncate rounded-lg border-gray-200 bg-transparent py-0 ps-2 pe-8 text-sm text-gray-950 dark:border-white/10 dark:text-white">
                @foreach (DateTimeZone::listIdentifiers() as $zone)
                    <option value="{{ $zone }}">{{ str_replace('_', ' ', $zone) }}</option>
                @endforeach
            </select>
        </label>
    </div>
    @include('sequences::components.trigger-rule')
    <h2 class="mt-6 mb-1 text-base font-semibold">{{ __('sequences::editor.exits') }}</h2>
    <p class="mb-4 text-xs text-gray-500 dark:text-gray-400">{{ __($synced ? 'sequences::editor.exit_sync' : 'sequences::editor.exit_manual') }}</p>
    <div data-exits class="divide-y divide-gray-100 rounded-2xl border border-gray-200 text-gray-600 dark:divide-white/10 dark:border-white/10 dark:text-gray-300">
        @if ($synced)
        <div class="flex min-h-12 flex-wrap items-center justify-between gap-x-3 gap-y-1 px-4 py-2">
            <div class="min-w-0 flex-1 basis-56">
                <p class="flex items-center gap-2 text-gray-950 dark:text-white"><x-filament::icon icon="lucide-reply" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::editor.exit_reply') }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::editor.exit_reply_hint') }}</p>
            </div>
            <span class="flex items-center gap-1 rounded-md bg-gray-100 px-2 py-0.5 text-xs font-medium dark:bg-white/10">
                <x-filament::icon icon="lucide-lock" class="size-3 shrink-0" />{{ __('sequences::editor.exit_always') }}
            </span>
        </div>
        <label class="flex min-h-12 cursor-pointer flex-wrap items-center justify-between gap-x-3 gap-y-1 px-4 py-2">
            <span class="min-w-0 flex-1 basis-56">
                <span class="flex items-center gap-2 text-gray-950 dark:text-white"><x-filament::icon icon="lucide-calendar-check" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::editor.exit_meeting') }}</span>
                <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::editor.exit_meeting_hint') }}</span>
            </span>
            <span class="flex items-center gap-2 text-xs font-medium">
                <span x-text="$wire.settings.exit_on_meeting ? @js(__('sequences::editor.exit_on')) : @js(__('sequences::editor.exit_off'))"></span>
                <input type="checkbox" role="switch" data-exit-meeting wire:model="settings.exit_on_meeting" class="peer sr-only" />
                <span class="flex h-4 w-6 items-center rounded-full bg-gray-300 px-0.5 peer-checked:justify-end peer-checked:bg-primary-600 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary-500 dark:bg-gray-600">
                    <span class="size-3 rounded-full bg-white shadow-xs"></span>
                </span>
            </span>
        </label>
        @endif
        <div class="flex min-h-12 flex-wrap items-center justify-between gap-x-3 gap-y-2 px-4 py-2" role="group" aria-labelledby="exit-stages-label">
            <div class="min-w-0 flex-1 basis-56">
                <p id="exit-stages-label" class="flex items-center gap-2 text-gray-950 dark:text-white"><x-filament::icon icon="lucide-flag" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::editor.exit_stage') }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::editor.exit_stage_hint') }}</p>
                <p class="text-xs font-medium" x-show="!$wire.settings.exit_stages.length">{{ $stages ? __('sequences::editor.exit_none') : __('sequences::editor.exit_stage_empty') }}</p>
                @if (array_diff($sequence->draft->exitStages, array_keys($stages)))
                    <p role="status" data-exit-stage-removed class="mt-1 flex items-start gap-1 text-xs font-medium text-amber-800 dark:text-amber-300">
                        <x-filament::icon icon="lucide-triangle-alert" class="mt-0.5 size-3.5 shrink-0" />{{ __('sequences::editor.exit_stage_removed') }}
                    </p>
                @endif
            </div>
            <div class="flex max-w-full flex-wrap gap-1">
                @foreach ($stages as $id => $name)
                    <label class="max-w-full cursor-pointer" wire:key="exit-stage-{{ $id }}">
                        <input type="checkbox" value="{{ $id }}" data-exit-stage wire:model="settings.exit_stages" class="peer sr-only" />
                        <span class="flex h-8 max-w-full items-center gap-1 rounded-md border border-gray-200 px-2 text-xs font-medium peer-checked:border-primary-300 peer-checked:bg-primary-50 peer-checked:text-primary-700 peer-focus-visible:outline-2 peer-checked:[&>svg]:block dark:border-white/10 dark:peer-checked:border-primary-400 dark:peer-checked:bg-primary-500/10 dark:peer-checked:text-primary-300">
                            <x-filament::icon icon="lucide-check" class="hidden size-3 shrink-0" />
                            <span class="truncate">{{ $name }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </div>
    </div>
    <h2 class="mt-6 mb-4 text-base font-semibold">{{ __('sequences::editor.enrollment') }}</h2>
    <div class="rounded-2xl border border-gray-200 bg-gray-50/80 p-4 dark:border-white/10 dark:bg-white/5">
        <div class="flex items-center justify-between gap-2">
            <p>{{ $sequence->publishedVersion ? __('sequences::editor.published', ['number' => $sequence->publishedVersion->ordinal]) : __('sequences::editor.publish_first') }}</p>
            @include('sequences::components.status')
        </div>
        @if ($authority['state'] === 'tasks')
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::editor.manual') }}</p>
        @endif
    </div>
    @include('sequences::components.authority')
</div>
