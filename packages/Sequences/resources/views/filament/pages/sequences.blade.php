@use('Relaticle\Sequences\Data\Step')
@use('Relaticle\Sequences\Models\Sequence')

<x-filament-panels::page class="fi-edge-to-edge-page">
    @php
        $currentAuthor = $authors->get($author);
        $directions = ['asc' => 'lucide-arrow-up-narrow-wide', 'desc' => 'lucide-arrow-down-wide-narrow'];
    @endphp

    <div class="fi-filter-bar flex-wrap" x-data="{ key: 'sequence:' + location.pathname }"
        x-on:livewire:navigate.document="
            const link = [...document.querySelectorAll('[data-open-sequence]')].find(link => link.href === $event.detail.url.href);
            if (link) sessionStorage.setItem(key, JSON.stringify([link.id, $el.closest('.fi-layout').scrollTop]));
        "
        x-init="$nextTick(() => {
            const [id, top] = JSON.parse(sessionStorage.getItem(key) || '[]');
            sessionStorage.removeItem(key);
            const link = document.getElementById(id);
            if (link) {
                $el.closest('.fi-layout').scrollTop = top;
                link.focus({ preventScroll: true });
            }
        })">
        <div class="flex min-w-0 flex-wrap items-center gap-2 max-sm:order-last">
            <x-filament::dropdown placement="bottom-start" width="w-56" shift size>
                <x-slot name="trigger">
                    <button type="button" class="fi-filter-ghost fi-set" data-sequence-sort>
                        <x-filament::icon :icon="$directions[$order]" />
                        <span class="fi-filter-muted">{{ __('filament/panel.tables.filters.sorted_by') }}</span>
                        {{ __('sequences::sequences.'.$column) }}
                    </button>
                </x-slot>

                <div data-sequence-sort-panel>
                    @foreach (['sort' => ['created_at' => 'lucide-calendar-days', 'name' => 'lucide-type'], 'direction' => $directions] as $property => $choices)
                        <div class="fi-dropdown-list not-first:border-t not-first:border-gray-100 dark:not-first:border-white/10">
                            @foreach ($choices as $key => $icon)
                                @php($selected = ($property === 'sort' ? $column : $order) === $key)
                                <x-filament::dropdown.list.item
                                    :icon="$icon" data-sort="{{ $key }}" :aria-current="$selected ? 'true' : null"
                                    wire:click="$set('{{ $property }}', '{{ $key }}')"
                                >
                                    {{ __('sequences::sequences.'.$key) }}
                                    @if ($selected)
                                        <x-slot name="badge"><x-filament::icon icon="lucide-check" class="fi-menu-check" /></x-slot>
                                    @endif
                                </x-filament::dropdown.list.item>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </x-filament::dropdown>

            <span class="fi-filter-sep max-sm:hidden"></span>
            <div @class(['min-w-0', 'fi-filter-chip' => filled($author)])>
                @if (filled($author))
                    <span class="fi-filter-seg fi-filter-field">
                        <x-filament::icon icon="lucide-user-round" />
                        {{ __('sequences::sequences.created_by') }}
                    </span>
                    <span class="fi-filter-seg fi-filter-cond">{{ __('sequences::sequences.is') }}</span>
                @endif
                <x-filament::dropdown placement="bottom-start" width="w-56" shift size class="fi-view-settings min-w-0" wire:key="sequence-author">
                    <x-slot name="trigger" class="h-full min-w-0">
                        <button type="button" data-sequence-filter @class(['fi-filter-ghost' => blank($author), 'fi-filter-seg fi-filter-val h-full max-w-full!' => filled($author)])>
                            @if (filled($author))
                                @if ($currentAuthor)
                                    <img class="size-menu-icon rounded-full" src="{{ $currentAuthor->profile_photo_url }}" alt="" />
                                @endif
                                <span>{{ $currentAuthor?->name ?? __('sequences::sequences.former_member') }}</span>
                            @else
                                <x-filament::icon icon="lucide-sliders-horizontal" />
                                {{ __('sequences::sequences.filter') }}
                            @endif
                        </button>
                    </x-slot>

                    <div
                        data-sequence-author-panel class="fi-ta-views-panel"
                        x-data="{ query: '', matches(name) { return name.includes(this.query.trim().toLowerCase()) } }"
                        x-init="$el.closest('.fi-dropdown-panel').addEventListener('dropdown-opened', () => { query = ''; window.avoidsSearchFocus() || $nextTick(() => $refs.authorSearch.focus()) })"
                    >
                        <label class="fi-ta-views-search">
                            <x-filament::icon icon="lucide-search" />
                            <input type="search" id="author-search" x-ref="authorSearch" x-model="query"
                                x-on:keydown.arrow-down.prevent="$nextTick(() => focusMenuItem('first'))"
                                placeholder="{{ __('sequences::sequences.search_authors') }}" aria-label="{{ __('sequences::sequences.search_authors') }}" />
                        </label>
                        <div class="fi-ta-views-scroll" x-ref="authors">
                            @foreach ($authors as $member)
                                <x-filament::dropdown.list.item
                                    data-author="{{ $member->id }}" data-name="{{ mb_strtolower($member->name) }}"
                                    x-bind:hidden="!matches($el.dataset.name)" :aria-current="$author === $member->id ? 'true' : null"
                                    wire:click="$set('author', '{{ $member->id }}')"
                                >
                                    <span class="flex items-center gap-2">
                                        <img class="size-menu-icon rounded-full" src="{{ $member->profile_photo_url }}" alt="" />
                                        <span class="truncate">{{ $member->name }}</span>
                                    </span>
                                    @if ($author === $member->id)
                                        <x-slot name="badge"><x-filament::icon icon="lucide-check" class="fi-menu-check" /></x-slot>
                                    @endif
                                </x-filament::dropdown.list.item>
                            @endforeach
                            <p class="p-2 text-sm text-gray-500 dark:text-gray-400" x-show="! [...$refs.authors.querySelectorAll('[data-name]')].some(row => matches(row.dataset.name))">
                                {{ __('sequences::sequences.no_authors') }}
                            </p>
                        </div>
                    </div>
                </x-filament::dropdown>
                @if (filled($author))
                    <button type="button" data-clear-author class="fi-filter-seg fi-filter-more" wire:click="$set('author', '')" aria-label="{{ __('sequences::sequences.clear_author') }}">
                        <x-filament::icon icon="lucide-x" />
                    </button>
                @endif
            </div>
        </div>

        <div class="fi-view-controls ms-auto max-sm:w-full">
            <div class="fi-ta-search-field min-w-0 max-sm:me-auto" x-data="{ expanded: @js(filled($search)) }">
                <x-filament::button color="gray" size="sm" class="size-8" x-bind:hidden="expanded" data-sequence-search x-ref="openSearch"
                    x-on:click="expanded = true; $nextTick(() => $refs.search.focus())" :aria-label="__('sequences::sequences.search')">
                    <x-filament::icon icon="lucide-search" class="size-4" />
                </x-filament::button>
                <div x-cloak x-bind:hidden="!expanded" class="sm:w-48">
                    <x-filament::input.wrapper prefix-icon="lucide-search">
                        <x-filament::input type="search" id="sequence-search" x-ref="search" wire:model.live.debounce.250ms="search"
                            x-on:blur="expanded = !!$el.value" x-on:keydown.escape.prevent.stop="$wire.$set('search', ''); expanded = false; $nextTick(() => $refs.openSearch.focus())"
                            :placeholder="__('sequences::sequences.search')" :aria-label="__('sequences::sequences.search')" />
                    </x-filament::input.wrapper>
                </div>
            </div>
            <x-filament::dropdown placement="bottom-end" width="w-56" shift size>
                <x-slot name="trigger">
                    <x-filament::button color="gray" size="sm" class="fi-view-settings-trigger" data-sequence-settings>
                        <x-filament::icon icon="lucide-layout-grid" class="fi-view-settings-icon" />
                        <span class="fi-view-settings-text">{{ __('filament/panel.tables.views.settings') }}</span>
                    </x-filament::button>
                </x-slot>
                <div class="fi-dropdown-list" data-sequence-settings-panel>
                    @foreach (['cards' => 'lucide-layout-grid', 'table' => 'lucide-table-2'] as $mode => $icon)
                        <x-filament::dropdown.list.item :icon="$icon" data-display="{{ $mode }}" wire:click="$set('display', '{{ $mode }}')" :aria-current="$display === $mode ? 'true' : null">
                            {{ __('sequences::sequences.'.$mode) }}
                            @if ($display === $mode)
                                <x-slot name="badge"><x-filament::icon icon="lucide-check" class="fi-menu-check" /></x-slot>
                            @endif
                        </x-filament::dropdown.list.item>
                    @endforeach
                </div>
            </x-filament::dropdown>
            <x-filament::button color="gray" size="sm" class="fi-view-settings-trigger" data-open-suppressions
                x-on:click="$dispatch('open-modal', { id: 'sequence-suppressions' })">
                <x-filament::icon icon="lucide-mail-x" class="fi-view-settings-icon" />
                <span class="fi-view-settings-text">{{ __('sequences::suppressions.title') }}</span>
            </x-filament::button>
            @can('create', Sequence::class)
                <x-filament::button icon="lucide-plus" size="sm" class="shrink-0" data-new-sequence wire:click="openDraft" x-on:click="$el.focus()">
                    {{ __('sequences::sequences.new') }}
                </x-filament::button>
            @endcan
        </div>
    </div>

    @if ($ownConsents)
        <ul data-own-consents class="divide-y divide-gray-100 border-b border-gray-200 px-4 text-sm lg:px-6 dark:divide-white/10 dark:border-white/10">
            @foreach ($ownConsents as $consent)
                <li wire:key="own-consent-{{ $consent['id'] }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
                    <span class="min-w-0 flex-1 basis-56 wrap-anywhere">{{ __('sequences::authority.own_consent', ['name' => $consent['name']]) }}</span>
                    <x-filament::button size="sm" color="gray" data-revoke-own-consent wire:click="revokeConsent('{{ $consent['id'] }}')" wire:loading.attr="disabled">
                        {{ __('sequences::authority.revoke_consent') }}
                    </x-filament::button>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($sequences->isEmpty())
        <div class="flex flex-col items-center gap-2 px-4 py-24 text-center text-sm text-gray-500 dark:text-gray-400" role="status">
            <x-filament::icon icon="lucide-send-horizontal" class="mb-2 size-6" />
            @if (filled($search) || filled($author) || ! $sequences->onFirstPage())
                <p class="font-medium text-gray-950 dark:text-white">{{ __('sequences::sequences.no_results') }}</p>
                <x-filament::link wire:click="clearFilters" tag="button">{{ __('filament/panel.tables.filters.clear') }}</x-filament::link>
            @else
                <p class="font-medium text-gray-950 dark:text-white">{{ __('sequences::sequences.empty') }}</p>
                @can('create', Sequence::class)
                    <p>{{ __('sequences::sequences.empty_hint') }}</p>
                @endcan
            @endif
        </div>
    @elseif ($display === 'table')
        <table data-sequences-table class="w-full table-fixed divide-y divide-gray-200 text-start text-sm dark:divide-white/10">
            <thead class="bg-gray-50 text-xs text-gray-500 dark:bg-white/5 dark:text-gray-400">
                <tr>
                    @foreach (['name', 'runs', 'created_by', 'created_at', 'status'] as $field)
                        <th @class(['px-4 py-2 text-start font-medium lg:px-6', 'hidden lg:table-cell' => in_array($field, ['created_by', 'created_at'], true), 'w-28 lg:w-32' => $field === 'status', 'w-24 sm:w-auto' => $field === 'runs', 'sm:w-1/3' => $field === 'name'])>
                            {{ __('sequences::sequences.'.$field) }}
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @foreach ($sequences as $sequence)
                    @php($creator = $authors->get($sequence->author_id))
                    <tr wire:key="row-{{ $sequence->id }}" class="group hover:bg-gray-50 dark:hover:bg-white/5">
                        <td class="px-4 lg:px-6">
                            <div class="flex items-center gap-1 py-2">
                                @include('sequences::components.library-link')
                            </div>
                        </td>
                        <td class="px-4 lg:px-6">@include('sequences::components.library-runs')</td>
                        <td class="hidden px-4 lg:table-cell lg:px-6">
                            <span class="flex items-center gap-2">
                                @if ($creator)
                                    <img class="size-5 rounded-full" src="{{ $creator->profile_photo_url }}" alt="" />
                                @endif
                                <span class="truncate">{{ $creator?->name ?? __('sequences::sequences.former_member') }}</span>
                            </span>
                        </td>
                        <td class="hidden px-4 lg:table-cell lg:px-6">{{ $sequence->created_at->timezone(auth()->user()->effectiveTimezone())->isoFormat('ll') }}</td>
                        <td class="px-4 lg:px-6">@include('sequences::components.status')</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <div class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,var(--container-3xs)),1fr))] gap-3 p-4 lg:px-6">
            @foreach ($sequences as $sequence)
                <div data-sequence-card wire:key="card-{{ $sequence->id }}"
                    class="group relative flex min-w-0 flex-col gap-2.5 rounded-xl border border-gray-200 bg-white p-2.5 text-sm font-medium hover:border-gray-300 hover:shadow-sm dark:border-white/10 dark:bg-gray-900 dark:hover:border-white/25">
                    @php($steps = $sequence->draft->steps)
                    <div class="flex h-16 w-full items-center justify-center rounded-lg border border-gray-200/70 bg-gray-50 dark:border-white/10 dark:bg-white/5">
                        @foreach (array_slice($steps, 0, 5) ?: [null] as $step)
                            @unless ($loop->first)<span class="h-px w-3 bg-gray-300 dark:bg-white/20"></span>@endunless
                            <span class="grid size-7 place-items-center rounded-lg bg-primary-50 text-primary-700 ring-1 ring-primary-200 ring-inset dark:bg-primary-500/15 dark:text-primary-300 dark:ring-primary-400/20"
                                @if ($step) data-preview-kind="{{ $step->kind }}" aria-label="{{ $step->label() }}" role="img" @endif>
                                <x-filament::icon :icon="$step ? Step::ICONS[$step->kind] : 'lucide-send-horizontal'" class="size-3.5" />
                            </span>
                        @endforeach
                        @if (count($steps) > 5)<span class="ms-2 text-xs text-gray-500 dark:text-gray-400">+{{ count($steps) - 5 }}</span>@endif
                    </div>
                    <div class="flex w-full items-center justify-between gap-2">
                        @include('sequences::components.library-link')
                        @include('sequences::components.status')
                    </div>
                    @include('sequences::components.library-runs')
                </div>
            @endforeach
        </div>
    @endif

    @if ($sequences->hasPages())
        <x-filament::pagination :paginator="$sequences" class="p-4 lg:px-6" />
    @endif

    @if ($sequenceId || auth()->user()->can('create', Sequence::class))
        <x-filament::modal id="sequence-draft" wire:submit.prevent="saveDraft" width="md" footer-actions-alignment="end"
            :heading="$sequenceId ? __('sequences::sequences.rename') : __('sequences::sequences.new')">
            <div class="grid gap-2 text-sm">
                <label class="font-medium" for="sequence-name">{{ __('sequences::sequences.sequence_name') }}</label>
                <x-filament::input.wrapper :valid="! $errors->has('name')">
                    <x-filament::input id="sequence-name" wire:model="name" :maxlength="Sequence::NAME_MAX_LENGTH" autofocus />
                </x-filament::input.wrapper>
                @error('name')
                    <p role="alert" class="text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror
                @if ($conflictingName !== null)
                    <div role="alert" class="space-y-1 rounded-lg bg-gray-50 p-3 dark:bg-white/5">
                        <p>{{ __('sequences::sequences.conflict') }}</p>
                        <p class="font-medium wrap-anywhere">{{ __('sequences::sequences.current_name', ['name' => $conflictingName]) }}</p>
                    </div>
                @endif
            </div>
            <x-slot name="footerActions">
                <x-filament::button color="gray" x-on:click="close()">{{ __('sequences::sequences.cancel') }}</x-filament::button>
                <x-filament::button data-save-sequence type="submit" wire:target="saveDraft">
                    {{ $conflictingName !== null ? __('sequences::sequences.retry') : __('sequences::sequences.save') }}
                </x-filament::button>
            </x-slot>
        </x-filament::modal>
    @endif

    <x-filament::modal id="sequence-suppressions" width="lg" :heading="__('sequences::suppressions.title')">
        <livewire:sequences.suppressions lazy />
    </x-filament::modal>
</x-filament-panels::page>
