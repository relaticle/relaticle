@use('Illuminate\Support\Facades\Date')
@use('Relaticle\Sequences\Data\Step')
@use('Relaticle\Sequences\Data\Trigger')

@php
    $rule = $this->settings->trigger;
    $state = $entry['state'];
    $on = in_array($state, [Trigger::REVIEW, Trigger::AUTOMATIC, 'fallback', 'blocked'], true);
    $held = in_array($state, ['fallback', 'blocked'], true);
    $when = $entry['at'] ? Date::parse($entry['at'])->setTimezone(auth()->user()->effectiveTimezone())->translatedFormat(__('formats.php.date_time')) : null;
    $published = $sequence->publishedVersion?->definition->trigger?->toArray();
@endphp

<h2 id="entry-heading" class="scroll-mt-40 text-base font-semibold outline-none" tabindex="-1">{{ __('sequences::trigger.heading') }}</h2>
<p class="mt-1 mb-3 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::trigger.hint') }}</p>
<section data-entry="{{ $state }}" aria-labelledby="entry-heading" x-data="{ confirming: null }"
    class="divide-y divide-gray-100 rounded-xl border border-gray-200 text-gray-600 dark:divide-white/10 dark:border-white/10 dark:text-gray-300">
    <x-sequences::settings-row wire:key="entry-state-{{ $state }}-{{ $entry['version_id'] }}-{{ $entry['at'] }}">
        <div class="min-w-0 flex-1 basis-56">
            <p role="status" data-entry-state class="flex items-center gap-2 font-medium text-gray-950 dark:text-white">
                <x-filament::icon :icon="match ($state) { Trigger::AUTOMATIC => 'lucide-zap', Trigger::REVIEW, 'fallback' => 'lucide-eye', 'blocked' => 'lucide-triangle-alert', Trigger::OFF => 'lucide-circle-pause', default => 'lucide-circle-dashed' }"
                    @class(['size-4 shrink-0', 'text-success-600 dark:text-success-400' => $on && ! $held, 'text-warning-600 dark:text-warning-400' => $held, 'text-gray-500 dark:text-gray-400' => ! $on]) />
                {{ __('sequences::trigger.state_'.$state) }}
            </p>
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ match (true) {
                $state === 'none' => __('sequences::trigger.state_none_hint'),
                $state === 'fallback' => __('sequences::trigger.state_fallback_hint', ['name' => $entry['by']]),
                $state === 'blocked' => __('sequences::trigger.state_blocked_hint'),
                $state === Trigger::OFF && ! $entry['by'] => __('sequences::trigger.state_off_hint'),
                default => __('sequences::trigger.state_'.$state.'_by', ['name' => $entry['by'], 'time' => $when]),
            } }}</p>
            @if ($on && ! $entry['accepting'])
                <p data-entry-waiting class="mt-1 flex items-start gap-1 text-xs font-medium text-warning-700 dark:text-warning-400">
                    <x-filament::icon icon="lucide-triangle-alert" class="mt-0.5 size-3.5 shrink-0" />{{ __('sequences::trigger.waiting') }}
                </p>
            @endif
            @error('trigger')<p role="alert" data-entry-error class="mt-1 text-xs font-medium text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
        </div>
        @if ($state === 'none' && $rule === null)
            <x-filament::button size="sm" color="gray" icon="lucide-plus" data-entry-add x-on:click="land($wire.addTrigger(), '[data-entry-entity]')" wire:target="addTrigger" wire:loading.attr="disabled">{{ __('sequences::trigger.add') }}</x-filament::button>
        @elseif ($state !== 'none' && $entry['canSwitch'])
            <div class="flex flex-wrap items-center gap-2">
                @if (! $on || $state === 'blocked')
                    <x-filament::button size="sm" color="gray" icon="lucide-eye" data-entry-on x-on:click="land($wire.switchTrigger('{{ $entry['version_id'] }}', '{{ Trigger::REVIEW }}'), '#entry-heading')" wire:target="switchTrigger" wire:loading.attr="disabled">
                        {{ __('sequences::trigger.turn_on') }}
                    </x-filament::button>
                @endif
                @if (in_array($state, [Trigger::REVIEW, 'fallback'], true))
                    <x-filament::button size="sm" color="gray" icon="lucide-zap" data-entry-automatic aria-controls="confirm-automatic"
                        x-bind:aria-expanded="confirming === 'automatic'" x-on:click="confirming = 'automatic'">
                        {{ __('sequences::trigger.automatic') }}
                    </x-filament::button>
                @endif
                @if (in_array($state, [Trigger::AUTOMATIC, 'fallback'], true))
                    <x-filament::button size="sm" color="gray" data-entry-review x-on:click="land($wire.switchTrigger('{{ $entry['version_id'] }}', '{{ Trigger::REVIEW }}'), '#entry-heading')" wire:target="switchTrigger" wire:loading.attr="disabled">
                        {{ __('sequences::trigger.review_again') }}
                    </x-filament::button>
                @endif
                @if ($on)
                    <x-filament::button size="sm" color="gray" data-entry-off x-on:click="land($wire.switchTrigger('{{ $entry['version_id'] }}', '{{ Trigger::OFF }}'), '#entry-heading')" wire:target="switchTrigger" wire:loading.attr="disabled">
                        {{ __('sequences::trigger.turn_off') }}
                    </x-filament::button>
                @endif
            </div>
        @endif
        @if (in_array($state, [Trigger::REVIEW, 'fallback'], true) && $entry['canSwitch'])
            <x-sequences::confirm-row id="automatic" action="switchTrigger('{{ $entry['version_id'] }}', '{{ Trigger::AUTOMATIC }}')" focus="#entry-heading" color="primary" data-entry-confirm
                class="w-full border-t border-gray-100 pt-2 dark:border-white/10" :hint="__('sequences::trigger.automatic_hint')" :label="__('sequences::trigger.automatic_confirm')" />
        @endif
    </x-sequences::settings-row>
    @if ($rule === null && $state !== 'none')
        <x-sequences::settings-row>
            <span class="min-w-0 flex-1 basis-56 text-xs">{{ $published ? __('sequences::trigger.unpublished') : '' }}</span>
            <x-filament::button size="sm" color="gray" icon="lucide-plus" data-entry-add x-on:click="land($wire.addTrigger(), '[data-entry-entity]')" wire:target="addTrigger" wire:loading.attr="disabled">{{ __('sequences::trigger.add') }}</x-filament::button>
        </x-sequences::settings-row>
    @elseif ($rule !== null)
        <x-sequences::settings-row data-entry-rule role="group" aria-label="{{ __('sequences::trigger.rule') }}" wire:key="entry-rule">
            <span class="flex items-center gap-2 text-gray-950 dark:text-white"><x-filament::icon icon="lucide-log-in" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::trigger.when') }}</span>
            <div class="flex max-w-full flex-1 flex-wrap items-center justify-end gap-2">
                <x-filament::input.wrapper class="max-w-full">
                    <x-filament::input.select data-entry-entity aria-label="{{ __('sequences::trigger.entity') }}" x-effect="$el.value = $wire.settings.trigger?.entity" wire:change="setTrigger('entity', $event.target.value)">
                        @foreach (Step::ENTITIES as $entity)
                            <option value="{{ $entity }}" @selected($rule['entity'] === $entity)>{{ __('sequences::record.entity_'.$entity) }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                <x-filament::input.wrapper class="max-w-full">
                    <x-filament::input.select data-entry-event aria-label="{{ __('sequences::trigger.event') }}" x-effect="$el.value = $wire.settings.trigger?.event" wire:change="setTrigger('event', $event.target.value)">
                        @foreach ([Trigger::CREATED, Trigger::CHANGED] as $event)
                            <option value="{{ $event }}" @selected($rule['event'] === $event)>{{ __('sequences::trigger.event_'.$event) }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
                @if ($rule['event'] === Trigger::CHANGED && $triggerChoices)
                    <x-filament::input.wrapper class="max-w-full" wire:key="entry-field-{{ $rule['entity'] }}">
                        <x-filament::input.select data-entry-field aria-label="{{ __('sequences::trigger.field') }}" x-effect="$el.value = $wire.settings.trigger?.field" wire:change="setTrigger('field', $event.target.value)">
                            @foreach ($triggerChoices as $code => $choice)
                                <option value="{{ $code }}" @selected($rule['field'] === $code)>{{ $choice['label'] }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                    <span>{{ __('sequences::trigger.into') }}</span>
                    <x-filament::input.wrapper class="max-w-full" wire:key="entry-value-{{ $rule['entity'] }}-{{ $rule['field'] }}">
                        <x-filament::input.select data-entry-value aria-label="{{ __('sequences::trigger.value') }}" x-effect="$el.value = $wire.settings.trigger?.value ?? ''" wire:change="setTrigger('value', $event.target.value)">
                            <option value="" disabled @selected($rule['value'] === null)>{{ __('sequences::trigger.choose_value') }}</option>
                            @foreach ($triggerChoices[$rule['field']]['options'] ?? [] as $id => $name)
                                <option value="{{ $id }}" @selected($rule['value'] === (string) $id)>{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                @elseif ($rule['event'] === Trigger::CHANGED)
                    <span data-entry-no-fields class="text-xs font-medium text-warning-700 dark:text-warning-400">{{ __('sequences::trigger.no_fields') }}</span>
                @endif
            </div>
        </x-sequences::settings-row>
        @if ($rule['filter'])
            <x-sequences::settings-row data-entry-filter>
                <div class="min-w-0 flex-1 basis-56">
                    <p class="flex items-center gap-2 text-gray-950 dark:text-white"><x-filament::icon icon="lucide-list-filter" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::trigger.filter') }}</p>
                    <code class="mt-1 block max-h-24 overflow-auto rounded-md bg-gray-100 px-2 py-1 text-xs wrap-anywhere dark:bg-white/10">{{ json_encode($rule['filter'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code>
                </div>
                <x-filament::button size="sm" color="gray" data-entry-filter-remove x-on:click="land($wire.setTrigger('filter', null), '[data-entry-remove]')" wire:target="setTrigger" wire:loading.attr="disabled">{{ __('sequences::trigger.filter_remove') }}</x-filament::button>
            </x-sequences::settings-row>
        @endif
        <x-sequences::settings-row role="group" aria-labelledby="entry-sources-label">
            <div class="min-w-0 flex-1 basis-56">
                <p id="entry-sources-label" class="flex items-center gap-2 text-gray-950 dark:text-white"><x-filament::icon icon="lucide-waypoints" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::trigger.sources') }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::trigger.sources_hint') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                @foreach (['imports', 'mailbox'] as $source)
                    <div class="flex items-center gap-2 text-xs font-medium">
                        <span id="entry-{{ $source }}-label">{{ __('sequences::trigger.'.$source) }}</span>
                        <span class="text-gray-500 dark:text-gray-400" x-text="$wire.settings.trigger?.{{ $source }} ? @js(__('sequences::trigger.counts')) : @js(__('sequences::trigger.ignored'))"></span>
                        <span class="flex" x-on:click="$dispatch('input')">
                            <x-filament::toggle state="$wire.$entangle('settings.trigger.{{ $source }}')" :data-entry-imports="$source === 'imports'" :data-entry-mailbox="$source === 'mailbox'" aria-labelledby="entry-{{ $source }}-label" />
                        </span>
                    </div>
                @endforeach
            </div>
        </x-sequences::settings-row>
        <x-sequences::settings-row>
            <span data-entry-unpublished class="min-w-0 flex-1 basis-56 text-xs">{{ $rule != $published ? __('sequences::trigger.unpublished') : '' }}</span>
            <x-filament::button size="sm" color="gray" data-entry-remove x-on:click="land($wire.removeTrigger(), '[data-entry-add]')" wire:target="removeTrigger" wire:loading.attr="disabled">{{ __('sequences::trigger.remove') }}</x-filament::button>
        </x-sequences::settings-row>
    @endif
</section>
