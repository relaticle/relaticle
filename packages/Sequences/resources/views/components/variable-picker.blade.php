@php($list = 'variables-'.$field.'-'.$id)

@if ($rich)
    <div class="flex min-h-10 flex-wrap items-center gap-1 border-t border-gray-100 py-1 dark:border-white/10" x-show="!preview" data-field-toolbar>
        @foreach (['bold' => 'lucide-bold', 'italic' => 'lucide-italic'] as $mark => $icon)
            <button type="button" class="fi-filter-ghost fi-set px-1.5!" x-on:mousedown.prevent x-on:click="toggle('{{ $mark }}')"
                x-bind:aria-pressed="marks.{{ $mark }} ? 'true' : 'false'" x-bind:class="marks.{{ $mark }} && 'bg-gray-100 dark:bg-white/10'"
                aria-label="{{ __('sequences::variables.'.$mark) }}" title="{{ __('sequences::variables.'.$mark) }}">
                <x-filament::icon :icon="$icon" />
            </button>
        @endforeach
        <button type="button" class="fi-filter-ghost fi-set" data-insert-variable x-on:mousedown.prevent x-on:click="picking ? closePicker() : openPicker()"
            aria-haspopup="listbox" x-bind:aria-expanded="picking ? 'true' : 'false'" aria-controls="{{ $list }}">
            <x-filament::icon icon="lucide-braces" /> {{ __('sequences::variables.insert') }}
        </button>
        @if ($writing !== 'unavailable')
            @include('sequences::components.writing-popover', ['part' => 'trigger', 'labelled' => true])
        @endif
        @if ($templates->isNotEmpty())
            <x-filament::dropdown placement="bottom-start" width="w-64" shift size>
                <x-slot name="trigger">
                    <button type="button" class="fi-filter-ghost fi-set" data-insert-template title="{{ __('sequences::variables.template_copy') }}">
                        <x-filament::icon icon="lucide-file-text" /> {{ __('sequences::variables.template') }}
                    </button>
                </x-slot>
                <div class="fi-dropdown-list" data-template-menu>
                    @foreach ($templates as $templateId => $name)
                        <x-filament::dropdown.list.item icon="lucide-file-text"
                            x-on:click="(!$wire.steps['{{ $id }}'].subject && !$wire.steps['{{ $id }}'].body || confirm(@js(__('sequences::variables.template_replace')))) && $wire.insertTemplate('{{ $id }}', '{{ $templateId }}')">
                            {{ $name }}
                        </x-filament::dropdown.list.item>
                    @endforeach
                </div>
            </x-filament::dropdown>
        @endif
    </div>
@else
    <button type="button" class="fi-filter-ghost fi-set shrink-0 px-1.5!" data-insert-variable x-show="!preview" x-on:mousedown.prevent
        x-on:click="picking ? closePicker() : openPicker()" aria-haspopup="listbox" x-bind:aria-expanded="picking ? 'true' : 'false'" aria-controls="{{ $list }}"
        aria-label="{{ __('sequences::variables.insert') }}" title="{{ __('sequences::variables.insert') }}">
        <x-filament::icon icon="lucide-braces" />
    </button>
    @if ($writing !== 'unavailable')
        @include('sequences::components.writing-popover', ['part' => 'trigger', 'labelled' => false])
    @endif
@endif
@if ($writing !== 'unavailable')
    @include('sequences::components.writing-popover', ['part' => 'popover'])
@endif

<div x-cloak x-show="chip?.takesFallback && !picking && !preview" data-variable-fallback
    class="flex w-full flex-wrap items-center gap-x-2 gap-y-1 border-t border-gray-100 py-2 text-xs text-gray-600 dark:border-white/10 dark:text-gray-300">
    <label class="flex min-w-0 grow items-center gap-2">
        <span class="shrink-0">{{ __('sequences::variables.fallback') }}</span>
        <input type="text" maxlength="100" x-bind:value="chip?.fallback" x-on:input.stop="setFallback($event.target.value)"
            x-on:keydown.enter.prevent="focusEditor()" x-on:keydown.escape.stop.prevent="focusEditor()"
            class="h-8 min-w-0 grow rounded-md border-0 bg-white px-2 text-xs text-gray-950 ring-1 ring-gray-300 focus:ring-2 focus:ring-primary-500 dark:bg-white/5 dark:text-white dark:ring-white/20" />
    </label>
    <p class="w-full text-gray-500 dark:text-gray-400">
        {{ __('sequences::variables.fallback_hint') }}
        <span x-show="chip?.protected" class="inline-flex items-center gap-1">
            <x-filament::icon icon="lucide-lock" class="size-3.5" /> {{ __('sequences::variables.protected') }}
        </span>
    </p>
</div>

<div hidden x-bind:hidden="!picking" x-on:keydown.escape.stop.prevent="closePicker()" data-variable-picker data-menu-panel
    class="chat-menu-panel absolute start-0 top-full z-20 mt-1 flex max-h-[min(var(--spacing-menu-max),var(--menu-room,100dvh))] w-80 max-w-full flex-col overflow-hidden">
    <label class="flex h-menu-row shrink-0 items-center gap-2 px-2">
        <x-filament::icon icon="lucide-search" class="size-menu-icon shrink-0 text-gray-400" />
        <input type="text" x-ref="search" x-model="query" role="combobox" aria-expanded="true" aria-autocomplete="list" aria-controls="{{ $list }}"
            x-bind:aria-activedescendant="active ? '{{ $list }}-' + active : null"
            x-on:input.stop="active = options()[0]?.path ?? null"
            x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" x-on:keydown.enter.prevent="insert()"
            aria-label="{{ __('sequences::variables.search') }}" placeholder="{{ __('sequences::variables.search') }}"
            class="h-full min-w-0 grow border-0 bg-transparent p-0 text-sm text-gray-950 placeholder:text-gray-400 focus:ring-0 focus:outline-none dark:text-white" />
    </label>
    <div x-ref="list" id="{{ $list }}" role="listbox" aria-label="{{ __('sequences::variables.insert') }}"
        class="min-h-0 overflow-y-auto overscroll-contain border-t border-gray-100 pt-1 dark:border-white/10">
        <template x-for="group in picking ? groups() : []" x-bind:key="group.scope">
            <div role="group" x-bind:aria-label="group.label">
                <p class="px-2 pt-1 pb-0.5 text-xs font-medium text-gray-500 dark:text-gray-400" x-text="group.label"></p>
                <template x-for="variable in group.items" x-bind:key="variable.path">
                    <button type="button" role="option" tabindex="-1" class="chat-menu-row" data-variable-option
                        x-bind:id="'{{ $list }}-' + variable.path" x-bind:data-path="variable.path"
                        x-bind:aria-selected="active === variable.path ? 'true' : 'false'"
                        x-bind:class="active === variable.path && 'bg-[var(--surface-row-hover-bg)]'"
                        x-on:mousedown.prevent x-on:mousemove="active = variable.path" x-on:click="insert(variable.path)">
                        <span class="min-w-0 grow truncate" x-text="variable.label"></span>
                        <span class="max-w-[45%] shrink-0 truncate text-xs text-gray-500 dark:text-gray-400" x-text="variable.detail"></span>
                        <span x-show="variable.protected" class="shrink-0 text-gray-400" title="{{ __('sequences::variables.protected') }}">
                            <x-filament::icon icon="lucide-lock" class="size-menu-icon" />
                            <span class="sr-only">{{ __('sequences::variables.protected') }}</span>
                        </span>
                    </button>
                </template>
            </div>
        </template>
        <p x-show="picking && !options().length" class="px-2 py-3 text-gray-500 dark:text-gray-400">{{ __('sequences::variables.none') }}</p>
    </div>
</div>
