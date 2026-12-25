@use('Relaticle\Sequences\Data\Definition')

@php
    $activation = ['authority-heading', 'lucide-shield-check', __('sequences::authority.heading'), $waiting];
    $sections = [
        ...($unattended ? [$activation] : []),
        ['schedule-heading', 'lucide-calendar-clock', __('sequences::editor.schedule'), false],
        ['exits-heading', 'lucide-log-out', __('sequences::editor.exits'), $stageRemoved],
        ['emails-heading', 'lucide-mail', __('sequences::mail.settings.heading'), false],
        ...($unattended ? [] : [$activation]),
    ];
@endphp
<div x-cloak x-show="tab === 'settings'"
    x-data="{
        section: @js($sections[0][0]), landed: null,
        open(id) {
            const heading = document.getElementById(id);
            this.section = id;
            heading.focus({ preventScroll: true });
            heading.style.scrollMarginTop = this.$refs.header.getBoundingClientRect().bottom + 12 + 'px';
            heading.scrollIntoView({ block: 'start' });
            this.landed = this.scroller.scrollTop;
        },
        follow() {
            const { scrollTop, clientHeight, scrollHeight } = this.scroller;
            if (this.tab !== 'settings' || scrollTop === this.landed) return;
            const top = this.$refs.header.getBoundingClientRect().bottom;
            const line = top + (innerHeight - top) * scrollTop / (scrollHeight - clientHeight);
            const headings = [...this.$root.querySelectorAll('h2[id]')];
            this.section = (headings.findLast(heading => heading.getBoundingClientRect().top <= line) ?? headings[0]).id;
        },
    }"
    x-on:scroll.window.capture="[scroller, document].includes($event.target) && follow()" x-on:open-setting.window="$nextTick(() => open($event.detail))"
    class="flex-1 sequence-gutter flex flex-col gap-4 pt-4 pb-10 lg:flex-row lg:gap-8 lg:pt-6">
    <x-filament::tabs vertical data-settings-nav :label="__('sequences::editor.settings')" class="self-start bg-transparent! p-0! shadow-none! ring-0! max-lg:max-w-full max-lg:flex-row max-lg:gap-x-1 max-lg:overflow-x-auto! max-lg:[scrollbar-width:none] max-sm:-ms-2 max-sm:[&_button>.fi-icon]:hidden lg:sticky lg:top-20 lg:w-56 lg:shrink-0">
        @foreach ($sections as [$id, $icon, $label, $attention])
            <x-filament::tabs.item :icon="$icon" class="text-start max-lg:shrink-0 lg:whitespace-normal" alpine-active="section === '{{ $id }}'" x-bind:aria-current="section === '{{ $id }}'"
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
    <div class="min-w-0 max-w-3xl flex-1 space-y-8">
        @if ($unattended)
            <div wire:key="authority-first">@include('sequences::components.authority')</div>
        @endif
        <div>
            <h2 id="schedule-heading" class="mb-3 text-base font-semibold outline-none" tabindex="-1">{{ __('sequences::editor.schedule') }}</h2>
            <div class="sequence-card divide-y divide-gray-100 text-gray-600 dark:divide-white/10 dark:text-gray-300">
                <x-sequences::settings-row compact role="group" aria-labelledby="sequence-days">
                    <span id="sequence-days">{{ __('sequences::editor.days') }}</span>
                    <div class="flex w-full sm:w-72 gap-1">
                        @foreach (range(1, 7) as $day)
                            @php($date = today()->isoWeekday($day))
                            <label class="relative min-w-0 flex-1 cursor-pointer" title="{{ $date->isoFormat('dddd') }}">
                                <input type="checkbox" value="{{ $day }}" wire:model.number="settings.days" class="peer sr-only" aria-label="{{ $date->isoFormat('dddd') }}" />
                                <span class="grid h-9 place-items-center rounded-md border border-gray-200 text-xs font-medium peer-checked:border-primary-300 peer-checked:bg-primary-50 peer-checked:font-semibold peer-checked:text-primary-700 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary-500 dark:border-white/10 dark:peer-checked:border-primary-400 dark:peer-checked:bg-primary-500/10 dark:peer-checked:text-primary-300">{{ $date->isoFormat('dd') }}</span>
                            </label>
                        @endforeach
                    </div>
                </x-sequences::settings-row>
                <x-sequences::settings-row compact role="group" aria-labelledby="sequence-hours">
                    <span id="sequence-hours">{{ __('sequences::editor.hours') }}</span>
                    <div class="flex w-full sm:w-72 items-center gap-2">
                        @foreach (['starts_at', 'ends_at'] as $field)
                            @if ($loop->last)<span>–</span>@endif
                            <x-filament::input.wrapper class="min-w-0 flex-1">
                                <x-filament::input type="time" wire:model="settings.{{ $field }}" :aria-label="__('sequences::editor.'.$field)" />
                            </x-filament::input.wrapper>
                        @endforeach
                    </div>
                </x-sequences::settings-row>
                <x-sequences::settings-row compact>
                    <label for="sequence-timezone">{{ __('sequences::editor.timezone') }}</label>
                    <x-filament::input.wrapper class="w-full sm:w-72">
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
            <p class="sequence-hint mt-1 mb-3">{{ __($synced ? 'sequences::editor.exit_sync' : 'sequences::editor.exit_manual') }}</p>
            <div data-exits class="sequence-card divide-y divide-gray-100 text-gray-600 dark:divide-white/10 dark:text-gray-300">
                @if ($synced)
                    <x-sequences::settings-row compact>
                        <x-sequences::setting icon="lucide-reply" :name="__('sequences::editor.exit_reply')" :hint="__('sequences::editor.exit_reply_hint')" />
                        <x-filament::badge size="sm" color="gray" icon="lucide-lock">{{ __('sequences::editor.exit_always') }}</x-filament::badge>
                    </x-sequences::settings-row>
                    <x-sequences::settings-row compact>
                        <x-sequences::setting id="exit-meeting" icon="lucide-calendar-check" :name="__('sequences::editor.exit_meeting')" :hint="__('sequences::editor.exit_meeting_hint')" />
                        <span class="flex items-center gap-2 text-xs font-medium">
                            <span x-text="$wire.settings.exit_on_meeting ? @js(__('sequences::editor.exit_on')) : @js(__('sequences::editor.exit_off'))"></span>
                            <x-filament::toggle state="$wire.$entangle('settings.exit_on_meeting')" data-exit-meeting aria-labelledby="exit-meeting-label" aria-describedby="exit-meeting-hint" />
                        </span>
                    </x-sequences::settings-row>
                @endif
                <x-sequences::settings-row compact role="group" aria-labelledby="exit-stages-label" aria-describedby="exit-stages-hint">
                    <x-sequences::setting id="exit-stages" icon="lucide-flag" :name="__('sequences::editor.exit_stage')" :hint="__($stages ? 'sequences::editor.exit_stage_hint' : 'sequences::editor.exit_stage_empty')" />
                    @if (array_diff($sequence->draft->exitStages, array_keys($stages)))
                        <p role="status" data-exit-stage-removed class="flex w-full items-start gap-1 text-xs font-medium text-warning-700 sm:ps-7 dark:text-warning-400">
                            <x-filament::icon icon="lucide-triangle-alert" class="mt-0.5 size-3.5 shrink-0" />{{ __('sequences::editor.exit_stage_removed') }}
                        </p>
                    @endif
                    @if ($stages)
                        <div class="flex w-full flex-wrap gap-1.5 pb-1 sm:ps-7">
                            @foreach ($stages as $id => $name)
                                <x-sequences::choice-pill wrap value="{{ $id }}" data-exit-stage wire:key="exit-stage-{{ $id }}" wire:model="settings.exit_stages">{{ $name }}</x-sequences::choice-pill>
                            @endforeach
                        </div>
                    @endif
                </x-sequences::settings-row>
            </div>
        </div>
        <div>
            <h2 id="emails-heading" class="mb-3 text-base font-semibold outline-none" tabindex="-1">{{ __('sequences::mail.settings.heading') }}</h2>
            <div data-email-settings class="sequence-card divide-y divide-gray-100 text-gray-600 dark:divide-white/10 dark:text-gray-300">
                @foreach (['conversation' => ['lucide-messages-square', 'one_conversation'], 'signature' => ['lucide-signature', 'signature']] as $name => [$icon, $setting])
                    <x-sequences::settings-row compact>
                        <x-sequences::setting :id="'email-'.$name" :icon="$icon" :name="__('sequences::mail.settings.'.$name)" :hint="__('sequences::mail.settings.'.$name.'_hint')" />
                        <span class="flex items-center gap-2 text-xs font-medium">
                            <span x-text="$wire.settings.{{ $setting }} ? @js(__('sequences::editor.exit_on')) : @js(__('sequences::editor.exit_off'))"></span>
                            <x-filament::toggle state="$wire.$entangle('settings.{{ $setting }}')" :data-email-setting="$name" :aria-labelledby="'email-'.$name.'-label'" :aria-describedby="'email-'.$name.'-hint'" />
                        </span>
                    </x-sequences::settings-row>
                @endforeach
                <x-sequences::settings-row compact>
                    <x-sequences::setting id="email-unsubscribe" icon="lucide-mail-x" :name="__('sequences::mail.settings.unsubscribe')" :hint="__('sequences::mail.settings.unsubscribe_hint')" />
                    <x-filament::input.wrapper class="w-full sm:w-72">
                        <x-filament::input.select wire:model="settings.unsubscribe" data-email-unsubscribe aria-labelledby="email-unsubscribe-label" aria-describedby="email-unsubscribe-hint">
                            @foreach (Definition::UNSUBSCRIBE as $wording)
                                <option value="{{ $wording }}">{{ __('sequences::mail.unsubscribe.'.$wording) }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </x-sequences::settings-row>
            </div>
        </div>
        @unless ($unattended)
            <div wire:key="authority-last">@include('sequences::components.authority')</div>
        @endunless
    </div>
</div>
