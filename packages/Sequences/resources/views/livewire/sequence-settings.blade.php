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
    <h2 class="mt-6 mb-4 text-base font-semibold">{{ __('sequences::editor.enrollment') }}</h2>
    <div class="rounded-2xl border border-gray-200 bg-gray-50/80 p-4 dark:border-white/10 dark:bg-white/5">
        <div class="flex items-center justify-between gap-2">
            <p>{{ $sequence->publishedVersion ? __('sequences::editor.published', ['number' => $sequence->publishedVersion->ordinal]) : __('sequences::editor.publish_first') }}</p>
            @include('sequences::components.status')
        </div>
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::editor.manual') }}</p>
    </div>
</div>
