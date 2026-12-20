@use('Illuminate\Support\Facades\Date')
@use('Relaticle\Sequences\Data\Step')
@use('Relaticle\Sequences\Data\Trigger')

@php
    $rule = $this->settings->trigger;
    $state = $entry['state'];
    $on = in_array($state, [Trigger::REVIEW, Trigger::AUTOMATIC, 'fallback', 'blocked'], true);
    $held = in_array($state, ['fallback', 'blocked'], true);
    $when = $entry['at'] ? Date::parse($entry['at'])->setTimezone(auth()->user()->effectiveTimezone())->translatedFormat('j M Y, H:i') : null;
    $published = $sequence->publishedVersion?->definition->trigger?->toArray();
    $row = 'flex min-h-12 flex-wrap items-center justify-between gap-x-3 gap-y-2 px-4 py-2';
    $select = 'h-8 max-w-full truncate rounded-lg border-gray-200 bg-transparent py-0 ps-2 pe-8 text-sm text-gray-950 dark:border-white/10 dark:text-white';
    $switch = 'flex h-4 w-6 items-center rounded-full bg-gray-300 px-0.5 peer-checked:justify-end peer-checked:bg-primary-600 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-primary-500 dark:bg-gray-600';
@endphp

<h2 id="entry-heading" class="mt-6 mb-1 text-base font-semibold">{{ __('sequences::trigger.heading') }}</h2>
<p class="mb-4 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::trigger.hint') }}</p>
<section data-entry="{{ $state }}" aria-labelledby="entry-heading" x-data="{ confirming: false }"
    class="divide-y divide-gray-100 rounded-2xl border border-gray-200 text-gray-600 dark:divide-white/10 dark:border-white/10 dark:text-gray-300">
    <div class="{{ $row }}" wire:key="entry-state-{{ $state }}-{{ $entry['version_id'] }}-{{ $entry['at'] }}">
        <div class="min-w-0 flex-1 basis-56">
            <p role="status" data-entry-state class="flex items-center gap-2 font-medium text-gray-950 dark:text-white">
                <x-filament::icon :icon="match ($state) { Trigger::AUTOMATIC => 'lucide-zap', Trigger::REVIEW, 'fallback' => 'lucide-eye', 'blocked' => 'lucide-triangle-alert', Trigger::OFF => 'lucide-circle-pause', default => 'lucide-circle-dashed' }"
                    @class(['size-4 shrink-0', 'text-emerald-600 dark:text-emerald-400' => $on && ! $held, 'text-amber-800 dark:text-amber-300' => $held, 'text-gray-500 dark:text-gray-400' => ! $on]) />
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
                <p data-entry-waiting class="mt-1 flex items-start gap-1 text-xs font-medium text-amber-800 dark:text-amber-300">
                    <x-filament::icon icon="lucide-triangle-alert" class="mt-0.5 size-3.5 shrink-0" />{{ __('sequences::trigger.waiting') }}
                </p>
            @endif
            @error('trigger')<p role="alert" data-entry-error class="mt-1 text-xs font-medium text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
        </div>
        @if ($state !== 'none' && $entry['canSwitch'])
            <div class="flex flex-wrap items-center gap-2">
                @if (! $on || $state === 'blocked')
                    <x-filament::button size="sm" icon="lucide-eye" data-entry-on wire:click="switchTrigger('{{ $entry['version_id'] }}', '{{ Trigger::REVIEW }}')" wire:loading.attr="disabled">
                        {{ __('sequences::trigger.turn_on') }}
                    </x-filament::button>
                @endif
                @if (in_array($state, [Trigger::REVIEW, 'fallback'], true))
                    <x-filament::button size="sm" color="gray" icon="lucide-zap" data-entry-automatic x-bind:aria-expanded="confirming"
                        x-on:click="confirming = true; $nextTick(() => $refs.confirmEntry.querySelector('button').focus())">
                        {{ __('sequences::trigger.automatic') }}
                    </x-filament::button>
                @endif
                @if (in_array($state, [Trigger::AUTOMATIC, 'fallback'], true))
                    <x-filament::button size="sm" color="gray" data-entry-review wire:click="switchTrigger('{{ $entry['version_id'] }}', '{{ Trigger::REVIEW }}')" wire:loading.attr="disabled">
                        {{ __('sequences::trigger.review_again') }}
                    </x-filament::button>
                @endif
                @if ($on)
                    <x-filament::button size="sm" color="gray" data-entry-off wire:click="switchTrigger('{{ $entry['version_id'] }}', '{{ Trigger::OFF }}')" wire:loading.attr="disabled">
                        {{ __('sequences::trigger.turn_off') }}
                    </x-filament::button>
                @endif
            </div>
        @endif
        @if (in_array($state, [Trigger::REVIEW, 'fallback'], true) && $entry['canSwitch'])
            <div hidden x-bind:hidden="!confirming" x-ref="confirmEntry" class="flex w-full flex-wrap items-center gap-2 border-t border-gray-100 pt-2 dark:border-white/10"
                x-on:keydown.escape.stop.prevent="confirming = false; $nextTick(() => $root.querySelector('[data-entry-automatic]').focus())">
                <p class="min-w-0 flex-1 basis-56 text-xs">{{ __('sequences::trigger.automatic_hint') }}</p>
                <x-filament::button size="sm" data-entry-confirm wire:click="switchTrigger('{{ $entry['version_id'] }}', '{{ Trigger::AUTOMATIC }}')" wire:loading.attr="disabled">
                    {{ __('sequences::trigger.automatic_confirm') }}
                </x-filament::button>
                <x-filament::button size="sm" color="gray" x-on:click="confirming = false; $nextTick(() => $root.querySelector('[data-entry-automatic]').focus())">
                    {{ __('sequences::trigger.cancel') }}
                </x-filament::button>
            </div>
        @endif
    </div>
    @if ($rule === null)
        <div class="{{ $row }}">
            <span class="text-xs">{{ $published ? __('sequences::trigger.unpublished') : '' }}</span>
            <x-filament::button size="sm" color="gray" icon="lucide-plus" data-entry-add wire:click="addTrigger" wire:loading.attr="disabled">{{ __('sequences::trigger.add') }}</x-filament::button>
        </div>
    @else
        <div data-entry-rule role="group" aria-label="{{ __('sequences::trigger.rule') }}" class="{{ $row }}" wire:key="entry-rule-{{ md5(json_encode($rule)) }}">
            <span class="flex items-center gap-2 text-gray-950 dark:text-white"><x-filament::icon icon="lucide-log-in" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::trigger.when') }}</span>
            <div class="flex max-w-full flex-1 flex-wrap items-center justify-end gap-2">
                <select data-entry-entity aria-label="{{ __('sequences::trigger.entity') }}" wire:change="setTrigger('entity', $event.target.value)" class="{{ $select }}">
                    @foreach (Step::ENTITIES as $entity)
                        <option value="{{ $entity }}" @selected($rule['entity'] === $entity)>{{ __('sequences::record.entity_'.$entity) }}</option>
                    @endforeach
                </select>
                <select data-entry-event aria-label="{{ __('sequences::trigger.event') }}" wire:change="setTrigger('event', $event.target.value)" class="{{ $select }}">
                    @foreach ([Trigger::CREATED, Trigger::CHANGED] as $event)
                        <option value="{{ $event }}" @selected($rule['event'] === $event)>{{ __('sequences::trigger.event_'.$event) }}</option>
                    @endforeach
                </select>
                @if ($rule['event'] === Trigger::CHANGED && $triggerChoices)
                    <select data-entry-field aria-label="{{ __('sequences::trigger.field') }}" wire:change="setTrigger('field', $event.target.value)" class="{{ $select }}">
                        @foreach ($triggerChoices as $code => $choice)
                            <option value="{{ $code }}" @selected($rule['field'] === $code)>{{ $choice['label'] }}</option>
                        @endforeach
                    </select>
                    <span>{{ __('sequences::trigger.into') }}</span>
                    <select data-entry-value aria-label="{{ __('sequences::trigger.value') }}" wire:change="setTrigger('value', $event.target.value)" class="{{ $select }}">
                        <option value="" disabled @selected($rule['value'] === null)>{{ __('sequences::trigger.choose_value') }}</option>
                        @foreach ($triggerChoices[$rule['field']]['options'] ?? [] as $id => $name)
                            <option value="{{ $id }}" @selected($rule['value'] === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                @elseif ($rule['event'] === Trigger::CHANGED)
                    <span data-entry-no-fields class="text-xs font-medium text-amber-800 dark:text-amber-300">{{ __('sequences::trigger.no_fields') }}</span>
                @endif
            </div>
        </div>
        @if ($rule['filter'])
            <div data-entry-filter class="{{ $row }}">
                <div class="min-w-0 flex-1 basis-56">
                    <p class="flex items-center gap-2 text-gray-950 dark:text-white"><x-filament::icon icon="lucide-list-filter" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::trigger.filter') }}</p>
                    <code class="mt-1 block max-h-24 overflow-auto rounded-md bg-gray-100 px-2 py-1 text-xs wrap-anywhere dark:bg-white/10">{{ json_encode($rule['filter'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</code>
                </div>
                <x-filament::button size="sm" color="gray" data-entry-filter-remove wire:click="setTrigger('filter', null)" wire:loading.attr="disabled">{{ __('sequences::trigger.filter_remove') }}</x-filament::button>
            </div>
        @endif
        <div class="{{ $row }}" role="group" aria-labelledby="entry-sources-label">
            <div class="min-w-0 flex-1 basis-56">
                <p id="entry-sources-label" class="flex items-center gap-2 text-gray-950 dark:text-white"><x-filament::icon icon="lucide-waypoints" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::trigger.sources') }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::trigger.sources_hint') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                @foreach (['imports', 'mailbox'] as $source)
                    <label class="flex cursor-pointer items-center gap-2 text-xs font-medium">
                        <span>{{ __('sequences::trigger.'.$source) }}</span>
                        <span class="text-gray-500 dark:text-gray-400" x-text="$wire.settings.trigger?.{{ $source }} ? @js(__('sequences::trigger.counts')) : @js(__('sequences::trigger.ignored'))"></span>
                        <input type="checkbox" role="switch" data-entry-{{ $source }} wire:model="settings.trigger.{{ $source }}" class="peer sr-only" />
                        <span class="{{ $switch }}"><span class="size-3 rounded-full bg-white shadow-xs"></span></span>
                    </label>
                @endforeach
            </div>
        </div>
        <div class="{{ $row }}">
            <span data-entry-unpublished class="min-w-0 flex-1 basis-56 text-xs">{{ $rule != $published ? __('sequences::trigger.unpublished') : '' }}</span>
            <x-filament::button size="sm" color="gray" data-entry-remove wire:click="removeTrigger" wire:loading.attr="disabled">{{ __('sequences::trigger.remove') }}</x-filament::button>
        </div>
    @endif
</section>
