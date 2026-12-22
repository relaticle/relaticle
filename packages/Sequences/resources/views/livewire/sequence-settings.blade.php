@php($sections = [
    ['entry-heading', 'lucide-log-in', __('sequences::trigger.heading'), in_array($entry['state'], ['fallback', 'blocked'], true)],
    ['schedule-heading', 'lucide-calendar-clock', __('sequences::editor.schedule'), false],
    ['exits-heading', 'lucide-log-out', __('sequences::editor.exits'), array_diff($sequence->draft->exitStages, array_keys($stages)) !== []],
    ['authority-heading', 'lucide-shield-check', __('sequences::authority.heading'), ! in_array($authority['state'], ['tasks', 'active'], true) || $authority['unreviewed'] || $authority['unavailable']],
])
<div x-cloak x-show="tab === 'settings'"
    x-data="{
        section: 'entry-heading', sections: @js(array_column($sections, 0)), landed: null,
        open(id) {
            const heading = document.getElementById(id);
            this.section = id;
            heading.focus({ preventScroll: true });
            heading.style.scrollMarginTop = this.$refs.header.getBoundingClientRect().bottom + 12 + 'px';
            heading.scrollIntoView({ block: 'start' });
            this.landed = this.scroller.scrollTop;
        },
        land(done, place) {
            done.then(() => document.querySelector(place)?.focus(), () => {});
        },
        follow() {
            const { scrollTop, clientHeight, scrollHeight } = this.scroller;
            if (this.tab !== 'settings' || scrollTop === this.landed) return;
            const top = this.$refs.header.getBoundingClientRect().bottom;
            const line = top + (innerHeight - top) * scrollTop / (scrollHeight - clientHeight);
            this.section = this.sections.findLast(id => document.getElementById(id).getBoundingClientRect().top <= line) ?? this.sections[0];
        },
    }"
    x-on:scroll.window.capture="follow()"
    class="mx-auto flex max-w-5xl flex-col gap-6 px-4 py-6 sm:px-6 lg:flex-row lg:gap-10 lg:py-10">
    <x-filament::tabs vertical data-settings-nav :label="__('sequences::editor.settings')" class="self-start max-lg:flex-row max-lg:flex-wrap max-lg:gap-x-1 lg:sticky lg:top-24 lg:w-60 lg:shrink-0">
        @foreach ($sections as [$id, $icon, $label, $attention])
            <x-filament::tabs.item :icon="$icon" class="text-start whitespace-normal" alpine-active="section === '{{ $id }}'" x-bind:aria-current="section === '{{ $id }}'"
                x-on:click="open('{{ $id }}')">
                {{ $label }}
                @if ($attention)
                    <x-slot name="badge">
                        <span class="lg:ms-auto" title="{{ __('sequences::editor.attention') }}">
                            <x-filament::icon icon="lucide-circle-alert" class="size-4 text-warning-600 dark:text-warning-400" />
                            <span class="sr-only">{{ __('sequences::editor.attention') }}</span>
                        </span>
                    </x-slot>
                @endif
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>
    <div class="min-w-0 flex-1 space-y-10">
        <div>
            @include('sequences::components.trigger-rule')
        </div>
        <div>
            <h2 id="schedule-heading" class="mb-3 text-base font-semibold outline-none" tabindex="-1">{{ __('sequences::editor.schedule') }}</h2>
            <div class="divide-y divide-gray-100 rounded-xl border border-gray-200 text-gray-600 dark:divide-white/10 dark:border-white/10 dark:text-gray-300">
                <x-sequences::settings-row>
                    <span>{{ __('sequences::editor.days') }}</span>
                    <div class="flex gap-1">
                        @foreach (range(1, 7) as $day)
                            @php($date = today()->isoWeekday($day))
                            <label class="relative cursor-pointer" title="{{ $date->isoFormat('dddd') }}">
                                <input type="checkbox" value="{{ $day }}" wire:model.number="settings.days" class="peer sr-only" aria-label="{{ $date->isoFormat('dddd') }}" />
                                <span class="grid h-8 min-w-8 place-items-center rounded-md border border-gray-200 px-1 text-xs font-medium peer-checked:border-primary-300 peer-checked:bg-primary-50 peer-checked:text-primary-700 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary-500 dark:border-white/10 dark:peer-checked:border-primary-400 dark:peer-checked:bg-primary-500/10 dark:peer-checked:text-primary-300">{{ $date->isoFormat('dd') }}</span>
                            </label>
                        @endforeach
                    </div>
                </x-sequences::settings-row>
                <x-sequences::settings-row>
                    <span>{{ __('sequences::editor.hours') }}</span>
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach (['starts_at', 'ends_at'] as $field)
                            @if ($loop->last)<span>–</span>@endif
                            <x-filament::input.wrapper>
                                <x-filament::input type="time" wire:model="settings.{{ $field }}" :aria-label="__('sequences::editor.'.$field)" />
                            </x-filament::input.wrapper>
                        @endforeach
                    </div>
                </x-sequences::settings-row>
                <x-sequences::settings-row>
                    <label for="sequence-timezone">{{ __('sequences::editor.timezone') }}</label>
                    <x-filament::input.wrapper class="max-w-full">
                        <x-filament::input.select wire:model="settings.timezone" id="sequence-timezone">
                            @foreach (DateTimeZone::listIdentifiers() as $zone)
                                <option value="{{ $zone }}">{{ str_replace('_', ' ', $zone) }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </x-sequences::settings-row>
            </div>
        </div>
        <div>
            <h2 id="exits-heading" class="text-base font-semibold outline-none" tabindex="-1">{{ __('sequences::editor.exits') }}</h2>
            <p class="mt-1 mb-3 text-xs text-gray-500 dark:text-gray-400">{{ __($synced ? 'sequences::editor.exit_sync' : 'sequences::editor.exit_manual') }}</p>
            <div data-exits class="divide-y divide-gray-100 rounded-xl border border-gray-200 text-gray-600 dark:divide-white/10 dark:border-white/10 dark:text-gray-300">
                @if ($synced)
                <x-sequences::settings-row>
                    <div class="min-w-0 flex-1 basis-56">
                        <p class="flex items-center gap-2 text-gray-950 dark:text-white"><x-filament::icon icon="lucide-reply" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::editor.exit_reply') }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::editor.exit_reply_hint') }}</p>
                    </div>
                    <x-filament::badge size="sm" color="gray" icon="lucide-lock">{{ __('sequences::editor.exit_always') }}</x-filament::badge>
                </x-sequences::settings-row>
                <x-sequences::settings-row>
                    <span class="min-w-0 flex-1 basis-56">
                        <span id="exit-meeting-label" class="flex items-center gap-2 text-gray-950 dark:text-white"><x-filament::icon icon="lucide-calendar-check" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::editor.exit_meeting') }}</span>
                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::editor.exit_meeting_hint') }}</span>
                    </span>
                    <span class="flex items-center gap-2 text-xs font-medium">
                        <span x-text="$wire.settings.exit_on_meeting ? @js(__('sequences::editor.exit_on')) : @js(__('sequences::editor.exit_off'))"></span>
                        <span class="flex" x-on:click="$dispatch('input')">
                            <x-filament::toggle state="$wire.$entangle('settings.exit_on_meeting')" data-exit-meeting aria-labelledby="exit-meeting-label" />
                        </span>
                    </span>
                </x-sequences::settings-row>
                @endif
                <x-sequences::settings-row role="group" aria-labelledby="exit-stages-label">
                    <div class="min-w-0 flex-1 basis-56">
                        <p id="exit-stages-label" class="flex items-center gap-2 text-gray-950 dark:text-white"><x-filament::icon icon="lucide-flag" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::editor.exit_stage') }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::editor.exit_stage_hint') }}</p>
                        <p class="text-xs font-medium" x-show="!$wire.settings.exit_stages.length">{{ $stages ? __('sequences::editor.exit_none') : __('sequences::editor.exit_stage_empty') }}</p>
                        @if (array_diff($sequence->draft->exitStages, array_keys($stages)))
                            <p role="status" data-exit-stage-removed class="mt-1 flex items-start gap-1 text-xs font-medium text-warning-700 dark:text-warning-400">
                                <x-filament::icon icon="lucide-triangle-alert" class="mt-0.5 size-3.5 shrink-0" />{{ __('sequences::editor.exit_stage_removed') }}
                            </p>
                        @endif
                    </div>
                    <div class="flex max-w-full flex-wrap gap-1">
                        @foreach ($stages as $id => $name)
                            <x-sequences::choice-pill value="{{ $id }}" data-exit-stage wire:key="exit-stage-{{ $id }}" wire:model="settings.exit_stages">{{ $name }}</x-sequences::choice-pill>
                        @endforeach
                    </div>
                </x-sequences::settings-row>
            </div>
        </div>
        <div>
            @include('sequences::components.authority')
        </div>
    </div>
</div>
