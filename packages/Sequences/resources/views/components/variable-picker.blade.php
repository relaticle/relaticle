@use('App\Support\Media\UploadAllowlist')
@use('Relaticle\Sequences\Data\Definition')

@php($list = 'variables-'.$field.'-'.$id)

@if ($rich)
    <div class="sequence-tools" x-bind:hidden="preview" data-field-toolbar>
        <div>
            @include('sequences::components.format-tools')
        </div>
        <div>
        @if ($step['kind'] === 'email')
            @foreach (['image' => ['lucide-image', 'image/jpeg,image/png,image/gif,image/webp'], 'file' => ['lucide-paperclip', UploadAllowlist::emailAccept()]] as $kind => [$icon, $accept])
                <button type="button" class="sequence-tool" data-add-{{ $kind }} x-on:mousedown.prevent x-on:click="$el.nextElementSibling.click()" x-bind:disabled="uploading"
                    aria-label="{{ __('sequences::mail.compose.'.$kind) }}" title="{{ __('sequences::mail.compose.'.$kind) }}">
                    <x-filament::icon :icon="$icon" />
                </button>
                <input type="file" hidden data-{{ $kind }}-input accept="{{ $accept }}" @if ($kind === 'file') multiple @endif x-on:input.stop x-on:change.stop="upload($el, @js($kind === 'image'))" />
            @endforeach
        @endif
        <button type="button" class="sequence-tool" x-ref="insert" data-insert-variable x-on:mousedown.prevent x-on:click="picking ? close() : openPicker()"
            aria-haspopup="listbox" x-bind:aria-expanded="picking ? 'true' : 'false'" aria-controls="{{ $list }}">
            <x-filament::icon icon="lucide-braces" /> <span class="max-[22rem]:sr-only">{{ __('sequences::variables.insert') }}</span>
        </button>
        @if ($step['kind'] === 'email' && $writer)
            <button type="button" class="sequence-tool" data-insert-ai x-on:mousedown.prevent x-on:click="writing ? closeWriter() : openWriter()"
                x-bind:aria-expanded="writing ? 'true' : 'false'" aria-controls="writer-{{ $id }}" aria-label="{{ __('sequences::writing.add') }}" title="{{ __('sequences::writing.add') }}">
                <x-filament::icon icon="lucide-sparkles" /> {{ __('sequences::writing.button') }}
            </button>
        @endif
        @if ($templates->isNotEmpty())
            <x-filament::dropdown placement="bottom-start" width="w-64" shift size>
                <x-slot name="trigger">
                    <button type="button" class="sequence-tool" data-insert-template title="{{ __('sequences::variables.template_copy') }}">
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
        <span role="status" class="sequence-hint px-1.5 empty:hidden"><span x-cloak x-show="uploading" data-uploading>{{ __('sequences::mail.compose.uploading') }}</span></span>
    </div>
    <div x-bind:hidden="preview">
        @include('sequences::components.link-form')
    </div>
    @if ($step['kind'] === 'email')
        <form hidden x-bind:hidden="!writing || preview" id="writer-{{ $id }}" data-ai-form x-on:submit.prevent="applyWriter()" x-on:keydown.escape.stop.prevent="closeWriter()"
            class="flex w-full flex-wrap items-center gap-2 border-t border-gray-100 py-2 text-xs text-gray-600 dark:border-white/10 dark:text-gray-300">
            @if ($step['mode'] === 'automatic')
                <p data-needs-reader class="w-full">{{ __('sequences::writing.needs_reader') }}</p>
            @else
                <label class="flex min-w-0 grow basis-64 flex-wrap items-center gap-x-2 gap-y-1">
                    <span class="shrink-0">{{ __('sequences::writing.instruction') }}</span>
                    <x-filament::input.wrapper class="min-w-48 grow">
                        <x-filament::input type="text" maxlength="1000" autocomplete="off" x-ref="instruction" placeholder="{{ __('sequences::writing.instruction_placeholder') }}" aria-describedby="writer-problem-{{ $id }}"
                            x-bind:value="writing?.instruction" x-bind:aria-invalid="writing?.missing ? 'true' : 'false'" x-on:input.stop="writing.instruction = $event.target.value; writing.missing = false" />
                    </x-filament::input.wrapper>
                </label>
                <select data-ai-length class="sequence-select" aria-label="{{ __('sequences::writing.length') }}" x-bind:value="writing?.length" x-on:input.stop x-on:change.stop="writing.length = $event.target.value">
                    @foreach (Definition::PROMPT_LENGTHS as $length)
                        <option value="{{ $length }}">{{ __('sequences::writing.'.$length) }}</option>
                    @endforeach
                </select>
                <x-filament::button type="submit" size="sm" data-apply-ai wire:target="applyWriter"><span x-text="writing?.id ? @js(__('sequences::writing.update')) : @js(__('sequences::writing.insert'))">{{ __('sequences::writing.insert') }}</span></x-filament::button>
                <p id="writer-problem-{{ $id }}" role="alert" class="w-full font-medium text-danger-600 empty:hidden dark:text-danger-400" x-text="writing?.missing ? @js(__('sequences::writing.required')) : ''"></p>
                <p class="w-full text-gray-500 dark:text-gray-400">{{ __('sequences::writing.hint') }} @if ($metered){{ __('sequences::writing.cost') }}@endif</p>
            @endif
        </form>
    @endif
@else
    <div class="-me-1.5 flex shrink-0 items-center" x-bind:hidden="preview || answers('{{ $id }}')">
    <button type="button" class="sequence-tool" x-ref="insert" data-insert-variable x-on:mousedown.prevent
        x-on:click="picking ? close() : openPicker()" aria-haspopup="listbox" x-bind:aria-expanded="picking ? 'true' : 'false'" aria-controls="{{ $list }}"
        aria-label="{{ __('sequences::variables.insert') }}" title="{{ __('sequences::variables.insert') }}">
        <x-filament::icon icon="lucide-braces" />
    </button>
    </div>
@endif

<div hidden x-bind:hidden="!chip?.takesFallback || picking || preview" data-variable-fallback
    class="max-sm:order-1 flex w-full flex-wrap items-center gap-x-2 gap-y-1 border-t border-gray-100 py-2 text-xs text-gray-600 dark:border-white/10 dark:text-gray-300">
    <label class="flex min-w-0 grow items-center gap-2">
        <span class="shrink-0">{{ __('sequences::variables.fallback') }}</span>
        <x-filament::input.wrapper class="min-w-0 grow">
            <x-filament::input type="text" maxlength="100" x-bind:value="chip?.fallback" x-on:input.stop="setFallback($event.target.value)"
                x-on:keydown.enter.prevent="focusEditor()" x-on:keydown.escape.stop.prevent="focusEditor()" />
        </x-filament::input.wrapper>
    </label>
    <p class="w-full text-gray-500 dark:text-gray-400">
        {{ __('sequences::variables.fallback_hint') }}
        <span x-show="chip?.protected" class="inline-flex items-center gap-1">
            <x-filament::icon icon="lucide-lock" class="size-3.5" /> {{ __('sequences::variables.protected') }}
        </span>
    </p>
</div>

<div hidden x-bind:hidden="!picking" x-ref="picker" tabindex="-1" x-bind:style="place" x-on:keydown.escape.stop.prevent="close()" data-variable-picker data-menu-panel data-sheet x-bind:data-open="picking"
    x-on:focusout="if ($event.relatedTarget && !$el.contains($event.relatedTarget)) picking = false"
    class="chat-menu-panel absolute z-20 flex max-h-[min(var(--spacing-menu-max),var(--menu-room,100dvh))] w-80 max-w-full flex-col overflow-hidden outline-none">
    @include('filament.app.sheet-bar', ['title' => __('sequences::variables.insert')])
    <label class="fi-filter-find max-sm:px-5!" data-sheet-search>
        <x-filament::icon icon="lucide-search" />
        <input type="text" class="max-sm:ps-0!" x-ref="search" x-model="query" role="combobox" aria-expanded="true" aria-autocomplete="list" aria-controls="{{ $list }}"
            x-bind:aria-activedescendant="active ? '{{ $list }}-' + active : null"
            x-on:input.stop="active = options()[0]?.path ?? null"
            x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" x-on:keydown.enter.prevent="insert()"
            aria-label="{{ __('sequences::variables.search') }}" placeholder="{{ __('sequences::variables.search') }}" />
    </label>
    <div x-ref="list" id="{{ $list }}" data-sheet-list role="listbox" aria-label="{{ __('sequences::variables.insert') }}"
        class="min-h-0 overflow-y-auto overscroll-contain">
        <template x-for="group in picking ? groups() : []" x-bind:key="group.scope">
            <div role="group" x-bind:aria-label="group.label">
                <p class="px-2 pt-1 pb-0.5 text-xs font-medium text-gray-500 max-sm:px-3 max-sm:pt-3 max-sm:text-sm dark:text-gray-400" x-text="group.label"></p>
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
        <p x-show="picking && !options().length" class="fi-menu-empty">{{ __('sequences::variables.none') }}</p>
    </div>
</div>
