@use('Relaticle\Sequences\Data\Trigger')

@php
    $rule = $this->settings->trigger;
    $publishedTrigger = $sequence->publishedVersion?->definition->trigger;
    $published = $publishedTrigger?->toArray();
    $state = $entry['state'];
    $held = in_array($state, ['fallback', 'blocked'], true);
    $manual = $rule === null && $published === null;
    $incomplete = ! $publishedTrigger && ($rule['event'] ?? null) === Trigger::CHANGED && $rule['value'] === null;
@endphp

<section data-entry="{{ $state }}" wire:key="entry" aria-labelledby="entry-heading"
    x-data="{ expanded: false, confirming: null }" x-bind:class="detail && !preview && 'max-sm:hidden'"
    class="sequence-card text-gray-600 dark:text-gray-300">
    <div data-entry-summary class="flex min-h-11 items-center gap-2 px-3 py-2 sm:px-4 pointer-coarse:min-h-13">
        <x-filament::icon :icon="$held ? 'lucide-triangle-alert' : 'lucide-play'" @class(['size-4 shrink-0', 'text-warning-600 dark:text-warning-400' => $held]) />
        <div class="min-w-0 flex-1 wrap-anywhere">
            <h2 id="entry-heading" tabindex="-1" class="scroll-mt-40 font-medium text-gray-950 outline-none dark:text-white">
                <span @class(['sr-only' => ! $incomplete || $rule['field'] !== null])>{{ __('sequences::trigger.heading') }}</span>
                @if ($manual)
                    {{ __('sequences::trigger.manual') }}
                    <span class="sr-only">{{ __('sequences::trigger.state_none_hint') }}</span>
                @elseif ($publishedTrigger)
                    {{ $publishedTrigger->summary($sequence->workspace_id) }}
                @elseif (! $incomplete || $rule['field'] !== null)
                    {{ Trigger::from([...$rule, 'value' => $incomplete ? '…' : $rule['value']])->summary($sequence->workspace_id) }}
                @endif
            </h2>
            @if ($publishedTrigger || $incomplete || $version && $rule != $published)
                <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1" x-bind:hidden="expanded && !preview">
                    @if ($publishedTrigger)
                        <x-filament::badge size="sm" :color="match (true) { $held => 'warning', in_array($state, [Trigger::REVIEW, Trigger::AUTOMATIC], true) => 'success', default => 'gray' }">
                            {{ __($state === Trigger::REVIEW ? 'sequences::trigger.review' : 'sequences::trigger.state_'.$state) }}
                        </x-filament::badge>
                    @endif
                    @if ($incomplete)
                        <span class="text-xs text-warning-700 dark:text-warning-400">{{ __('sequences::trigger.needs_value') }}</span>
                    @elseif ($version && $rule != $published)
                        <span class="text-xs text-warning-700 dark:text-warning-400">{{ __('sequences::trigger.draft') }}</span>
                    @endif
                </p>
            @endif
        </div>
        @if ($manual)
            <button type="button" class="sequence-tool" data-entry-add x-bind:hidden="preview"
                x-on:click="expanded = true; land($wire.addTrigger(), '[data-entry-entity]')" wire:target="addTrigger" wire:loading.attr="disabled">
                <x-filament::icon icon="lucide-plus" />{{ __('sequences::trigger.add') }}
            </button>
        @else
            <button type="button" class="sequence-tool" data-entry-edit x-bind:hidden="preview" aria-controls="entry-details"
                x-bind:aria-expanded="expanded" x-on:click="confirming = null; expanded = !expanded">
                {{ __('sequences::trigger.edit') }}<x-filament::icon icon="lucide-chevron-down" class="transition" x-bind:class="expanded && 'rotate-180'" />
            </button>
        @endif
    </div>
    @unless ($manual)
        @include('sequences::components.trigger-rule')
    @endunless
</section>
