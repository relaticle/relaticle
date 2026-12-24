@use('Relaticle\Sequences\Data\Step')
@use('Relaticle\Sequences\Models\Sequence')

<x-filament-panels::page class="fi-edge-to-edge-page">
    @php
        $currentAuthor = $authors->get($author);
        $directions = ['asc' => 'lucide-arrow-up-narrow-wide', 'desc' => 'lucide-arrow-down-wide-narrow'];
    @endphp

    <div class="fi-filter-bar flex-wrap gap-y-2" x-data="{
            key: 'sequence:' + location.pathname,
            get scroller() {
                const layout = document.querySelector('.fi-layout');
                return getComputedStyle(layout).overflowY === 'visible' ? document.scrollingElement : layout;
            },
        }"
        x-on:livewire:navigate.document="
            const link = [...document.querySelectorAll('[data-open-sequence]')].find(link => link.href === $event.detail.url.href);
            if (link) sessionStorage.setItem(key, JSON.stringify([link.id, scroller.scrollTop]));
        "
        x-init="$nextTick(() => {
            const [id, top] = JSON.parse(sessionStorage.getItem(key) || '[]');
            sessionStorage.removeItem(key);
            const link = document.getElementById(id);
            if (link) {
                scroller.scrollTop = top;
                link.focus({ preventScroll: true });
            }
        })">
        <div class="flex min-w-0 flex-wrap items-center gap-1.5" role="group" aria-label="{{ __('filament/panel.tables.filters.bar') }}">
            <x-filament::dropdown placement="bottom-start" width="w-56" shift size>
                <x-slot name="trigger">
                    <button type="button" data-sequence-sort @class(['fi-filter-ghost', 'fi-set' => $isSorted])
                        aria-label="{{ $isSorted ? __('filament/panel.tables.filters.sort_set', ['column' => __('sequences::sequences.'.$column), 'direction' => __($order === 'asc' ? 'filament/panel.tables.filters.sort_ascending' : 'filament/panel.tables.filters.sort_descending')]) : __('filament/panel.tables.filters.sort') }}">
                        <x-filament::icon :icon="$directions[$order]" />
                        @if ($isSorted)
                            <span class="inline-flex gap-1 max-sm:hidden">
                                <span class="fi-filter-muted">{{ __('filament/panel.tables.filters.sorted_by') }}</span>
                                <span class="fi-filter-sorted-column">{{ __('sequences::sequences.'.$column) }}</span>
                            </span>
                        @else
                            <span class="max-sm:hidden">{{ __('filament/panel.tables.filters.sort') }}</span>
                        @endif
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

            <span class="fi-filter-sep" aria-hidden="true"></span>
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
                                <x-filament::icon icon="lucide-user-round" />
                                {{ __('sequences::sequences.created_by') }}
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
                            <p class="fi-menu-empty" x-show="! [...$refs.authors.querySelectorAll('[data-name]')].some(row => matches(row.dataset.name))">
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

        <div class="fi-ta-search-field ms-auto min-w-0" x-data="{ expanded: @js(filled($search)) }">
            <button type="button" class="fi-filter-ghost fi-set" x-bind:hidden="expanded" data-sequence-search x-ref="openSearch"
                x-on:click="expanded = true; $nextTick(() => $refs.search.focus())" aria-label="{{ __('sequences::sequences.search') }}">
                <x-filament::icon icon="lucide-search" />
            </button>
            <div x-cloak x-bind:hidden="!expanded" class="w-48 max-w-full">
                <x-filament::input.wrapper inline-prefix prefix-icon="lucide-search" class="h-7!">
                    <x-filament::input type="search" id="sequence-search" x-ref="search" wire:model.live.debounce.250ms="search"
                        x-on:blur="expanded = !!$el.value" x-on:keydown.escape.prevent.stop="$wire.$set('search', ''); expanded = false; $nextTick(() => $refs.openSearch.focus())"
                        :placeholder="__('sequences::sequences.search')" :aria-label="__('sequences::sequences.search')" />
                </x-filament::input.wrapper>
            </div>
        </div>
    </div>

    @if ($ownConsents)
        <section data-own-consents aria-labelledby="own-consents" class="sequence-gutter border-b border-gray-200 py-3 text-sm dark:border-white/10">
            <h2 id="own-consents" class="flex items-center gap-2 font-semibold"><x-filament::icon icon="lucide-mail" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::authority.senders') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100 dark:divide-white/10">
                @foreach ($ownConsents as $consent)
                    <li wire:key="own-consent-{{ $consent['id'] }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 last:pb-0">
                        <span class="min-w-0 flex-1 basis-56 wrap-anywhere text-gray-600 dark:text-gray-300">{{ __('sequences::authority.own_consent', ['name' => $consent['name']]) }}</span>
                        {{ ($this->revokeConsentAction)(['consent' => $consent['id']]) }}
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($sequences->isEmpty())
        @if (filled($search) || filled($author) || ! $sequences->onFirstPage())
            <x-filament::empty-state :contained="false" icon="lucide-funnel-x" icon-color="gray" role="status"
                :heading="__('filament/panel.tables.filters.empty_heading', ['records' => __('sequences::sequences.plural_label')])"
                :description="__('filament/panel.tables.filters.empty_description')">
                <x-slot name="footer">
                    <x-filament::button color="gray" icon="lucide-funnel-x" wire:click="clearFilters">{{ __('filament/panel.tables.filters.clear') }}</x-filament::button>
                </x-slot>
            </x-filament::empty-state>
        @else
            <x-filament::empty-state :contained="false" icon="lucide-send-horizontal" icon-color="gray" :heading="__('sequences::sequences.empty')">
                @can('create', Sequence::class)
                    <x-slot name="footer">
                        <x-filament::button icon="lucide-plus" data-create-first-sequence wire:click="openDraft" x-on:click="$el.focus()">{{ __('sequences::sequences.new') }}</x-filament::button>
                    </x-slot>
                @endcan
            </x-filament::empty-state>
        @endif
    @elseif ($display === 'table')
        <table data-sequences-table class="fi-ta-table table-fixed border-separate border-spacing-0 border-b border-gray-200/60 text-sm dark:border-white/5">
            <thead>
                <tr>
                    @foreach (['name', 'status', 'runs', 'created_by', 'created_at'] as $field)
                        <th scope="col" @class([
                            'fi-ta-header-cell border-r-gray-200/60 bg-(--surface-table-head-bg) leading-6 not-last:border-r dark:border-r-gray-800',
                            'lg:fi-visible' => in_array($field, ['created_by', 'created_at'], true),
                            'w-40' => $field === 'status',
                            'sm:fi-visible' => $field === 'runs',
                            'max-sm:ps-4 sm:w-2/5' => $field === 'name',
                        ])>
                            {{ __('sequences::sequences.'.$field) }}
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($sequences as $sequence)
                    @php($creator = $authors->get($sequence->author_id))
                    <tr wire:key="row-{{ $sequence->id }}" class="fi-ta-row fi-clickable group">
                        <td class="fi-ta-cell">
                            <div class="fi-ta-text flex flex-col justify-center whitespace-normal sm:h-10">
                                <div class="flex items-center gap-1">
                                    @include('sequences::components.library-link')
                                    @include('sequences::components.library-rename')
                                </div>
                                <div class="sm:hidden">@include('sequences::components.library-runs', ['display' => 'cards'])</div>
                            </div>
                        </td>
                        <td class="fi-ta-cell"><div class="fi-ta-text">@include('sequences::components.status')</div></td>
                        <td class="fi-ta-cell sm:fi-visible"><div class="fi-ta-text">@include('sequences::components.library-runs')</div></td>
                        <td class="fi-ta-cell lg:fi-visible">
                            <div class="fi-ta-text flex items-center gap-2">
                                @if ($creator)
                                    <img class="size-5 rounded-full" src="{{ $creator->profile_photo_url }}" alt="" />
                                @endif
                                <span class="truncate">{{ $creator?->name ?? __('sequences::sequences.former_member') }}</span>
                            </div>
                        </td>
                        <td class="fi-ta-cell lg:fi-visible"><div class="fi-ta-text">{{ $sequence->created_at->timezone(auth()->user()->effectiveTimezone())->translatedFormat(__('formats.php.date')) }}</div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <div class="sequence-gutter grid grid-cols-[repeat(auto-fill,minmax(min(100%,var(--container-3xs)),1fr))] gap-3 py-4">
            @foreach ($sequences as $sequence)
                <div data-sequence-card wire:key="card-{{ $sequence->id }}"
                    class="sequence-card group relative flex min-w-0 flex-col text-sm hover:shadow-sm hover:ring-gray-300 dark:hover:ring-white/25">
                    <div class="flex h-10 items-center justify-between gap-2 px-4 pt-2">
                        @include('sequences::components.status')
                        @include('sequences::components.library-rename')
                    </div>
                    <div class="px-4 pt-1">@include('sequences::components.library-link')</div>
                    @php($steps = $sequence->draft->steps)
                    <div class="mt-auto flex min-h-6 items-center gap-2 px-4 pt-3 pb-3">
                        @if ($steps)
                            <div class="flex items-center">
                                @foreach (array_slice($steps, 0, 4) as $step)
                                    @unless ($loop->first)<span class="h-px w-2 bg-gray-300 dark:bg-white/20"></span>@endunless
                                    <span class="sequence-marker" data-preview-kind="{{ $step->kind }}" aria-label="{{ $step->label() }}" role="img">
                                        <x-filament::icon :icon="Step::ICONS[$step->kind]" class="size-3.5" />
                                    </span>
                                @endforeach
                            </div>
                        @endif
                        <span class="sequence-hint">{{ trans_choice('sequences::sequences.step_count', count($steps)) }}</span>
                    </div>
                    <div class="border-t border-gray-100 px-4 py-2 dark:border-white/10">@include('sequences::components.library-runs')</div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($sequences->hasPages())
        <x-filament::pagination :paginator="$sequences" class="sequence-gutter pb-6" />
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
                    {{ $conflictingName !== null ? __('sequences::sequences.retry') : __('filament/panel.tables.views.save') }}
                </x-filament::button>
            </x-slot>
        </x-filament::modal>
    @endif

    <x-filament::modal id="sequence-suppressions" width="lg" :heading="__('sequences::suppressions.title')">
        <livewire:sequences.suppressions lazy />
    </x-filament::modal>
</x-filament-panels::page>
