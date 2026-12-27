@use('Illuminate\Support\Facades\Date')
@use('Relaticle\Sequences\Data\Step')

@php
    $inputs = $changeFields[$step['entity'] ?? ''] ?? [];
    $chosen = array_column($writes[$id], null, 'key');
    $zone = $this->settings->timezone;
    $local = static fn (mixed $value): string => is_string($value) ? (string) rescue(static fn (): string => Date::parse($value)->setTimezone($zone)->format('Y-m-d\TH:i'), '', false) : '';
    $control = 'min-w-0 flex-1 basis-40';
@endphp

{{-- A morph keeps what was typed into an unbound input, so a reloaded draft gets new ones. --}}
<div data-record-changes="{{ $id }}" wire:key="changes-{{ $id }}-{{ $loads }}" x-bind:hidden="preview" class="py-4 text-sm">
    <label class="flex flex-wrap items-center gap-2">
        <span class="sequence-hint w-36 shrink-0 max-sm:w-full">{{ __('sequences::record.entity') }}</span>
        <x-filament::input.wrapper class="max-w-full">
            <x-filament::input.select data-change-entity aria-label="{{ __('sequences::record.entity') }}" wire:change="setEntity('{{ $id }}', $event.target.value)">
                @foreach (Step::ENTITIES as $entity)
                    <option value="{{ $entity }}" @selected(($step['entity'] ?? null) === $entity)>{{ __('sequences::record.entity_'.$entity) }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    </label>
    <ul class="mt-3 space-y-3">
        @foreach ($chosen as $key => $write)
            @php($value = data_get($step['changes'], $key))
            @php($input = $inputs[$key] ?? ['label' => $write['label'], 'input' => 'gone', 'options' => []])
            <li data-change="{{ $key }}" wire:key="change-{{ $id }}-{{ $key }}" class="flex flex-wrap items-center gap-2">
                <span class="flex w-36 shrink-0 items-center gap-2 max-sm:w-full">
                    <span class="min-w-0 truncate font-medium sm:flex-1" title="{{ $input['label'] }}">{{ $input['label'] }}</span>
                    <x-filament::icon icon="lucide-arrow-right" class="size-3.5 shrink-0 text-gray-400 max-sm:rotate-90 dark:text-gray-500" />
                </span>
                @switch($input['input'])
                    @case('select')
                    @case('boolean')
                        <x-filament::input.wrapper class="{{ $control }}">
                            <x-filament::input.select data-change-value aria-label="{{ $input['label'] }}" wire:change="setChange('{{ $id }}', '{{ $key }}', $event.target.value)">
                                <option value="">{{ __('sequences::record.clear_value') }}</option>
                                @foreach ($input['options'] as $optionId => $name)
                                    <option value="{{ $optionId }}" @selected($value !== null && (string) (is_bool($value) ? (int) $value : $value) === (string) $optionId)>{{ $name }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        @break
                    @case('multi')
                        <div role="group" data-change-value aria-label="{{ $input['label'] }}" class="{{ $control }} flex flex-wrap gap-1"
                            x-on:change="$wire.setChange('{{ $id }}', '{{ $key }}', [...$el.querySelectorAll(':checked')].map(option => option.value))">
                            @foreach ($input['options'] as $optionId => $name)
                                <x-sequences::choice-pill value="{{ $optionId }}" :checked="in_array((string) $optionId, array_map(strval(...), (array) $value), true)">{{ $name }}</x-sequences::choice-pill>
                            @endforeach
                        </div>
                        @break
                    @case('list')
                        <x-filament::input.wrapper class="{{ $control }}">
                            <x-filament::input type="text" data-change-value aria-label="{{ $input['label'] }}"
                                value="{{ implode(', ', array_map(strval(...), array_filter((array) $value, is_scalar(...)))) }}" placeholder="{{ __('sequences::record.list_placeholder') }}"
                                wire:change="setChange('{{ $id }}', '{{ $key }}', $event.target.value.split(',').map((part) => part.trim()).filter(Boolean))" />
                        </x-filament::input.wrapper>
                        @break
                    @case('textarea')
                        <x-filament::input.wrapper class="{{ $control }}">
                            <textarea rows="2" data-change-value aria-label="{{ $input['label'] }}" class="block w-full border-0 bg-transparent px-3 py-1.5 text-sm leading-6 focus:ring-0 focus:outline-none"
                                wire:change="setChange('{{ $id }}', '{{ $key }}', $event.target.value)">{{ is_scalar($value) ? $value : '' }}</textarea>
                        </x-filament::input.wrapper>
                        @break
                    @case('gone')
                        <span class="flex-1 text-danger-600 dark:text-danger-400">{{ __('sequences::record.field_gone') }}</span>
                        @break
                    @default
                        <x-filament::input.wrapper class="{{ $control }}">
                            <x-filament::input type="{{ ['number' => 'number', 'date' => 'date', 'datetime' => 'datetime-local', 'color' => 'color'][$input['input']] ?? 'text' }}" :step="$input['input'] === 'number' ? 'any' : null"
                                :class="$input['input'] === 'color' ? 'h-9' : null" data-change-value aria-label="{{ $input['label'] }}" value="{{ $input['input'] === 'datetime' ? $local($value) : (is_scalar($value) ? $value : '') }}"
                                :maxlength="$key === 'name' ? 255 : null" wire:change="setChange('{{ $id }}', '{{ $key }}', $event.target.value)" />
                        </x-filament::input.wrapper>
                @endswitch
                @if ($key !== 'name' && in_array($value, [null, '', []], true) && $input['input'] !== 'gone')
                    <x-filament::badge size="sm" color="warning" data-change-clears>{{ __('sequences::record.clears') }}</x-filament::badge>
                @endif
                <x-filament::icon-button color="gray" size="sm" icon-size="sm" icon="lucide-x" class="m-0" data-remove-change :label="__('sequences::record.remove_field', ['field' => $input['label']])"
                    wire:click="removeChange('{{ $id }}', '{{ $key }}')" />
            </li>
        @endforeach
    </ul>
    @if ($remaining = array_diff_key($inputs, $chosen))
        <x-filament::input.wrapper class="mt-3 w-fit max-w-full sm:ms-38">
            <x-filament::input.select data-add-change aria-label="{{ __('sequences::record.add_field') }}" wire:change="setChange('{{ $id }}', $event.target.value, null); $event.target.value = ''">
                <option value="">{{ __('sequences::record.add_field') }}</option>
                @foreach ($remaining as $key => $input)
                    <option value="{{ $key }}">{{ $input['label'] }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>
    @endif
    <p class="sequence-hint mt-3 sm:ps-38">{{ __('sequences::record.changes_hint') }}</p>
    @error("steps.$index.changes")<p role="alert" class="mt-1 text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
</div>
<div hidden x-bind:hidden="!preview" data-read-changes="{{ $id }}" wire:key="read-changes-{{ $id }}" class="space-y-1 py-3 pointer-coarse:text-base">
    <p class="sequence-hint">{{ __('sequences::record.terms_change_'.$step['entity']) }}</p>
    <x-sequences::changes :changes="array_intersect_key($chosen, $inputs)" />
    @foreach (array_diff_key($chosen, $inputs) as $write)
        <p class="wrap-anywhere text-danger-600 dark:text-danger-400">{{ $write['label'] }}: {{ __('sequences::record.field_gone') }}</p>
    @endforeach
    @if ($chosen === [])
        <p class="text-gray-500 dark:text-gray-400">{{ __('sequences::record.changes_missing') }}</p>
    @endif
</div>
