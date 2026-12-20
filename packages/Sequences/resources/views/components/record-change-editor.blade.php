@use('Illuminate\Support\Facades\Date')
@use('Illuminate\Support\Str')
@use('Relaticle\Sequences\Data\Step')

@php
    $inputs = $changeFields[$step['entity'] ?? ''] ?? [];
    $chosen = [];
    foreach ((new Step($id, 'update', '', entity: $step['entity'] ?? null, changes: $step['changes'] ?? []))->changedFields() as $key) {
        $chosen[$key] = data_get($step['changes'], $key);
    }
    $zone = $this->settings->timezone;
    $local = static fn (mixed $value): string => is_string($value) ? (string) rescue(static fn (): string => Date::parse($value)->setTimezone($zone)->format('Y-m-d\TH:i'), '', false) : '';
    $control = 'h-8 min-w-0 flex-1 basis-40 rounded-md border border-gray-200 bg-white px-2 text-sm dark:border-white/10 dark:bg-gray-900';
@endphp

<div data-record-changes="{{ $id }}" class="border-b border-gray-100 py-3 text-sm dark:border-white/10">
    <label class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500 dark:text-gray-400">
        {{ __('sequences::record.entity') }}
        <select data-change-entity aria-label="{{ __('sequences::record.entity') }}" x-bind:disabled="preview" wire:change="setEntity('{{ $id }}', $event.target.value)"
            class="h-8 rounded-md border border-gray-200 bg-white py-0 ps-2 pe-7 text-sm text-gray-950 dark:border-white/10 dark:bg-gray-900 dark:text-white">
            @foreach (Step::ENTITIES as $entity)
                <option value="{{ $entity }}" @selected(($step['entity'] ?? null) === $entity)>{{ __('sequences::record.entity_'.$entity) }}</option>
            @endforeach
        </select>
    </label>
    <ul class="mt-2 space-y-2">
        @foreach ($chosen as $key => $value)
            @php($input = $inputs[$key] ?? ['label' => Str::after($key, '.'), 'input' => 'gone', 'options' => []])
            <li data-change="{{ $key }}" wire:key="change-{{ $id }}-{{ $key }}" class="flex flex-wrap items-center gap-2">
                <span class="w-36 shrink-0 truncate font-medium" title="{{ $input['label'] }}">{{ $input['label'] }}</span>
                @switch($input['input'])
                    @case('select')
                    @case('boolean')
                        <select data-change-value aria-label="{{ $input['label'] }}" x-bind:disabled="preview" class="{{ $control }} py-0"
                            wire:change="setChange('{{ $id }}', '{{ $key }}', $event.target.value)">
                            <option value="">{{ __('sequences::record.clear_value') }}</option>
                            @foreach ($input['options'] as $optionId => $name)
                                <option value="{{ $optionId }}" @selected($value !== null && (string) (is_bool($value) ? (int) $value : $value) === (string) $optionId)>{{ $name }}</option>
                            @endforeach
                        </select>
                        @break
                    @case('multi')
                        <select multiple data-change-value aria-label="{{ $input['label'] }}" x-bind:disabled="preview" class="{{ $control }} h-auto! py-1" size="{{ min(4, max(2, count($input['options']))) }}"
                            wire:change="setChange('{{ $id }}', '{{ $key }}', Array.from($event.target.selectedOptions).map((option) => option.value))">
                            @foreach ($input['options'] as $optionId => $name)
                                <option value="{{ $optionId }}" @selected(in_array((string) $optionId, array_map(strval(...), (array) $value), true))>{{ $name }}</option>
                            @endforeach
                        </select>
                        @break
                    @case('list')
                        <input type="text" data-change-value aria-label="{{ $input['label'] }}" x-bind:disabled="preview" class="{{ $control }}"
                            value="{{ implode(', ', array_map(strval(...), array_filter((array) $value, is_scalar(...)))) }}" placeholder="{{ __('sequences::record.list_placeholder') }}"
                            wire:change="setChange('{{ $id }}', '{{ $key }}', $event.target.value.split(',').map((part) => part.trim()).filter(Boolean))" />
                        @break
                    @case('textarea')
                        <textarea rows="2" data-change-value aria-label="{{ $input['label'] }}" x-bind:disabled="preview" class="{{ $control }} h-auto! py-1"
                            wire:change="setChange('{{ $id }}', '{{ $key }}', $event.target.value)">{{ is_scalar($value) ? $value : '' }}</textarea>
                        @break
                    @case('gone')
                        <span class="flex-1 text-danger-600 dark:text-danger-400">{{ __('sequences::record.field_gone') }}</span>
                        @break
                    @default
                        <input type="{{ ['number' => 'number', 'date' => 'date', 'datetime' => 'datetime-local', 'color' => 'color'][$input['input']] ?? 'text' }}" @if ($input['input'] === 'number') step="any" @endif
                            data-change-value aria-label="{{ $input['label'] }}" x-bind:disabled="preview" class="{{ $control }}" value="{{ $input['input'] === 'datetime' ? $local($value) : (is_scalar($value) ? $value : '') }}"
                            @if ($key === 'name') maxlength="255" @endif wire:change="setChange('{{ $id }}', '{{ $key }}', $event.target.value)" />
                @endswitch
                @if ($key !== 'name' && in_array($value, [null, '', []], true) && $input['input'] !== 'gone')
                    <span data-change-clears class="rounded-md bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-500/15 dark:text-amber-200">{{ __('sequences::record.clears') }}</span>
                @endif
                <button type="button" data-remove-change class="fi-filter-ghost fi-set px-1!" x-show="!preview" aria-label="{{ __('sequences::record.remove_field', ['field' => $input['label']]) }}"
                    wire:click="removeChange('{{ $id }}', '{{ $key }}')">
                    <x-filament::icon icon="lucide-x" />
                </button>
            </li>
        @endforeach
    </ul>
    @if ($remaining = array_diff_key($inputs, $chosen))
        <select data-add-change aria-label="{{ __('sequences::record.add_field') }}" x-show="!preview" class="mt-2 h-8 rounded-md border border-dashed border-gray-300 bg-transparent py-0 ps-2 pe-7 text-sm dark:border-white/20"
            wire:change="setChange('{{ $id }}', $event.target.value, null); $event.target.value = ''">
            <option value="">{{ __('sequences::record.add_field') }}</option>
            @foreach ($remaining as $key => $input)
                <option value="{{ $key }}">{{ $input['label'] }}</option>
            @endforeach
        </select>
    @endif
    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::record.changes_hint') }}</p>
    @error("steps.$index.changes")<p role="alert" class="mt-1 text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
</div>
