@use('Relaticle\Sequences\Data\SequenceOperation')
@use('Relaticle\Sequences\Models\Sequence')

<x-filament-panels::page class="fi-edge-to-edge-page">
    @php
        $currentAuthor = $authors->get($author);
        $directions = ['asc' => 'lucide-arrow-up-narrow-wide', 'desc' => 'lucide-arrow-down-wide-narrow'];
        $sorts = ['created_at' => 'lucide-calendar-days', 'name' => 'lucide-type', 'last_activity' => 'lucide-history', 'in_progress' => 'lucide-users'];
        $labels = [
            'created_at' => __('sequences::sequences.created_at'), 'name' => __('sequences::sequences.name'),
            'last_activity' => __('sequences::library.last_activity'), 'in_progress' => __('sequences::library.in_progress'),
            'asc' => __('sequences::sequences.asc'), 'desc' => __('sequences::sequences.desc'),
        ];
        $groupings = ['' => ['lucide-minus', __('sequences::library.no_group')], 'status' => ['lucide-circle-dot', __('sequences::sequences.status')], 'author' => ['lucide-user-round', __('sequences::sequences.created_by')]];
    @endphp

    <div class="fi-filter-bar items-start! gap-y-2 max-sm:flex-wrap" x-data="{
            key: 'sequence:' + location.pathname, filter: null,
            init() {
                // The control that asked can leave with the row or chip it sat on.
                this.$wire.$interceptMessage(({ onSuccess }) => {
                    const held = document.activeElement !== document.body;
                    onSuccess(({ onMorphed }) => onMorphed(() => {
                        if (!held || document.activeElement !== document.body) return;
                        (this.$root.querySelector(`[data-${this.filter}-filter]`) ?? this.$root.querySelector('[data-sequence-sort]')).focus();
                    }));
                });
            },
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
        <div class="sequence-library-scroll">
            <div class="sequence-library-tools" role="group" aria-label="{{ __('filament/panel.tables.filters.bar') }}">
                <x-filament::dropdown placement="bottom-start" width="w-56" shift size>
                    <x-slot name="trigger">
                        <button type="button" data-sequence-sort @class(['fi-filter-ghost', 'fi-set' => $isSorted])
                            aria-label="{{ $isSorted ? __('filament/panel.tables.filters.sort_set', ['column' => $labels[$column], 'direction' => __($order === 'asc' ? 'filament/panel.tables.filters.sort_ascending' : 'filament/panel.tables.filters.sort_descending')]) : __('filament/panel.tables.filters.sort') }}">
                            <x-filament::icon :icon="$directions[$order]" />
                            @if ($isSorted)
                                <span class="inline-flex gap-1 max-sm:hidden">
                                    <span class="fi-filter-muted">{{ __('filament/panel.tables.filters.sorted_by') }}</span>
                                    <span class="fi-filter-sorted-column">{{ $labels[$column] }}</span>
                                </span>
                            @else
                                <span class="max-sm:hidden">{{ __('filament/panel.tables.filters.sort') }}</span>
                            @endif
                        </button>
                    </x-slot>

                    <div data-sequence-sort-panel>
                        @foreach (['sort' => $sorts, 'direction' => $directions] as $property => $choices)
                            <div class="fi-dropdown-list not-first:border-t not-first:border-gray-100 dark:not-first:border-white/10">
                                @foreach ($choices as $key => $icon)
                                    @php($selected = ($property === 'sort' ? $column : $order) === $key)
                                    <x-filament::dropdown.list.item
                                        :icon="$icon" data-sort="{{ $key }}" :aria-current="$selected ? 'true' : null"
                                        wire:click="$set('{{ $property }}', '{{ $key }}')"
                                    >
                                        {{ $labels[$key] }}
                                        @if ($selected)
                                            <x-slot name="badge"><x-filament::icon icon="lucide-check" class="fi-menu-check" /></x-slot>
                                        @endif
                                    </x-filament::dropdown.list.item>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </x-filament::dropdown>

                <x-filament::dropdown placement="bottom-start" width="w-56" shift size wire:key="sequence-group">
                    <x-slot name="trigger">
                        <button type="button" data-sequence-group @class(['fi-filter-ghost', 'fi-set' => $grouping !== ''])
                            aria-label="{{ $grouping === '' ? __('sequences::library.group') : __('sequences::library.group_by').' '.$groupings[$grouping][1] }}">
                            <x-filament::icon icon="lucide-rows-3" />
                            @if ($grouping === '')
                                <span class="max-sm:hidden">{{ __('sequences::library.group') }}</span>
                            @else
                                <span class="inline-flex gap-1 max-sm:hidden">
                                    <span class="fi-filter-muted">{{ __('sequences::library.group_by') }}</span>
                                    <span class="fi-filter-sorted-column">{{ $groupings[$grouping][1] }}</span>
                                </span>
                            @endif
                        </button>
                    </x-slot>
                    <div class="fi-dropdown-list" data-sequence-group-panel>
                        @foreach ($groupings as $key => [$icon, $label])
                            <x-filament::dropdown.list.item :icon="$icon" data-group="{{ $key }}" :aria-current="$grouping === $key ? 'true' : null" wire:click="$set('group', '{{ $key }}')">
                                {{ $label }}
                                @if ($grouping === $key)
                                    <x-slot name="badge"><x-filament::icon icon="lucide-check" class="fi-menu-check" /></x-slot>
                                @endif
                            </x-filament::dropdown.list.item>
                        @endforeach
                    </div>
                </x-filament::dropdown>

                <span class="fi-filter-sep" aria-hidden="true"></span>
                <button type="button" data-favorites-filter @class(['fi-filter-ghost', 'fi-set' => $starred]) aria-pressed="{{ $starred ? 'true' : 'false' }}" wire:click="$toggle('starred')">
                    <x-filament::icon icon="lucide-star" @class(['fill-warning-400 text-warning-500' => $starred]) />
                    {{ __('sequences::library.favorites') }}
                </button>
                <x-sequences::filter-chip property="state" icon="lucide-circle-dot" add="lucide-circle-dot" :label="__('sequences::sequences.status')" :chosen="$status" :choices="array_map(static fn (string $status): array => [
                    'key' => $status, 'label' => Sequence::labelFor($status),
                ], SequenceOperation::STATUSES)" />
                <div @class(['min-w-0', 'fi-filter-chip' => filled($author)])>
                    @if (filled($author))
                        <span class="fi-filter-seg fi-filter-field">
                            <x-filament::icon icon="lucide-user-round" />
                            {{ __('sequences::sequences.created_by') }}
                        </span>
                        <span class="fi-filter-seg fi-filter-cond">{{ __('sequences::sequences.is') }}</span>
                    @endif
                    <x-filament::dropdown placement="bottom-start" width="w-56" shift size class="fi-view-settings min-w-0" :data-sheet-title="__('sequences::sequences.created_by')" wire:key="sequence-author">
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
        </div>

        <div class="fi-ta-search-field shrink-0" x-data="{ typing: false, get expanded() { return this.typing || !!this.$wire.search } }" x-bind:class="expanded && 'max-sm:basis-full'">
            <button type="button" class="fi-filter-ghost fi-set" x-bind:hidden="expanded" data-sequence-search x-ref="openSearch"
                x-on:click="typing = true; $nextTick(() => $refs.search.focus())" aria-label="{{ __('sequences::sequences.search') }}">
                <x-filament::icon icon="lucide-search" />
            </button>
            <div x-cloak x-bind:hidden="!expanded" class="sm:w-56">
                <x-filament::input.wrapper inline-prefix prefix-icon="lucide-search" class="h-7! focus-within:ring-primary-600! max-sm:h-11! dark:focus-within:ring-primary-500! pointer-coarse:h-11!">
                    <div class="flex h-full items-center">
                        <x-filament::input inline-prefix type="search" id="sequence-search" x-ref="search" wire:model.live.debounce.250ms="search" class="min-w-0 flex-1 max-sm:text-base pointer-coarse:text-base [&::-webkit-search-cancel-button]:hidden"
                            x-on:focus="typing = true" x-on:blur="typing = false" x-on:keydown.escape.prevent.stop="$wire.$set('search', ''); typing = false; $nextTick(() => $refs.openSearch.focus())"
                            :placeholder="__('sequences::sequences.search')" :aria-label="__('sequences::sequences.search')" />
                        <button type="button" data-clear-search class="sequence-tool me-1 h-5! min-w-5! p-0! pointer-coarse:size-9!" x-bind:hidden="!$wire.search"
                            x-on:click="$wire.$set('search', ''); $refs.search.focus()" aria-label="{{ __('filament/panel.phone.clear') }}">
                            <x-filament::icon icon="lucide-x" />
                        </button>
                    </div>
                </x-filament::input.wrapper>
            </div>
        </div>
    </div>

    @if ($ended)
        <div class="px-4 pt-4 lg:px-6">@include('sequences::components.ended')</div>
    @endif

    @if ($ownConsents)
        <section data-own-consents aria-labelledby="own-consents" class="border-b border-gray-200 px-4 py-3 text-sm lg:px-6 dark:border-white/10">
            <h2 id="own-consents" class="font-semibold">{{ __('sequences::authority.own_consents') }}</h2>
            <p class="sequence-hint">{{ __('sequences::authority.own_consents_hint') }}</p>
            <ul class="mt-1 divide-y divide-gray-100 dark:divide-white/10">
                @foreach ($ownConsents as $consent)
                    <li wire:key="own-consent-{{ $consent['id'] }}" class="flex items-center gap-x-3 py-2 last:pb-0">
                        <span class="min-w-0 flex-1 wrap-anywhere">{{ $consent['name'] }}</span>
                        {{ ($this->revokeConsentAction)(['consent' => $consent['id']]) }}
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($sequences->isEmpty())
        @if ($isFiltered || ! $sequences->onFirstPage())
            <x-filament::empty-state :contained="false" icon="lucide-funnel-x" icon-color="gray" role="status"
                :heading="__('filament/panel.tables.filters.empty_heading', ['records' => __('sequences::sequences.plural_label')])"
                :description="__('filament/panel.tables.filters.empty_description')">
                <x-slot name="footer">
                    <x-filament::button color="gray" icon="lucide-funnel-x" wire:click="clearFilters">{{ __('filament/panel.tables.filters.clear') }}</x-filament::button>
                </x-slot>
            </x-filament::empty-state>
        @else
            <x-filament::empty-state :contained="false" icon="lucide-send-horizontal" icon-color="gray" :heading="__('sequences::sequences.empty')"
                :description="__('sequences::subscribe.body')">
                @can('create', Sequence::class)
                    <x-slot name="footer">
                        <x-filament::button icon="lucide-plus" data-create-first-sequence wire:click="openDraft" x-on:click="$el.focus()">{{ __('sequences::sequences.new') }}</x-filament::button>
                    </x-slot>
                @endcan
            </x-filament::empty-state>
            @can('create', Sequence::class)
                @include('sequences::components.ready-made')
            @endcan
        @endif
    @elseif ($display === 'table')
        <table data-sequences-table x-on:click="
                const link = $event.target.closest('a, button, .fi-dropdown-panel') ? null : $event.target.closest('.fi-ta-row')?.querySelector('[data-open-sequence]');
                if (link) $event.metaKey || $event.ctrlKey ? window.open(link.href) : link.click();
            "
            class="fi-ta-table table-fixed border-separate border-spacing-0 border-b border-gray-200/60 text-sm max-sm:block dark:border-white/5">
            <thead class="max-sm:hidden">
                <tr>
                    @foreach (['name', 'status', 'runs', 'created_by', 'created_at'] as $field)
                        <th scope="col" @class([
                            'fi-ta-header-cell border-r-gray-200/60 bg-(--surface-table-head-bg) leading-6 not-last:border-r dark:border-r-gray-800',
                            'sm:max-lg:ps-4!' => $field === 'name',
                            'w-40' => $field === 'status',
                            'w-60 max-lg:border-r-0!' => $field === 'runs',
                            'w-40 lg:fi-visible max-xl:border-r-0!' => $field === 'created_by',
                            'w-36 xl:fi-visible' => $field === 'created_at',
                        ])>
                            {{ __('sequences::sequences.'.$field) }}
                        </th>
                    @endforeach
                </tr>
            </thead>
            @foreach ($groups as $heading => $listed)
                <tbody wire:key="group-{{ $heading }}" class="max-sm:block">
                    @if ($grouping !== '')
                        {{-- The heading spans the three columns every table has. The last two come with a wider screen. --}}
                        <tr class="sequence-group-row">
                            <th scope="rowgroup" colspan="3" data-sequence-group-heading class="px-4 py-2 text-start text-xs font-medium text-gray-600 lg:px-6 dark:text-gray-400">{{ $heading }}</th>
                            <td class="fi-ta-cell lg:fi-visible"></td>
                            <td class="fi-ta-cell xl:fi-visible"></td>
                        </tr>
                    @endif
                    @foreach ($listed as $sequence)
                        @php($creator = $authors->get($sequence->author_id))
                        <tr wire:key="row-{{ $sequence->id }}" class="fi-ta-row fi-clickable group cursor-pointer max-sm:block max-sm:border-0! max-sm:active:bg-gray-100 max-sm:dark:active:bg-white/5">
                            <td class="fi-ta-cell sequence-row-name">
                                <div class="flex items-center gap-1 max-sm:gap-2.5 sm:h-10">
                                    @include('sequences::components.library-star')
                                    <div class="min-w-0 flex-1">
                                        @include('sequences::components.library-link')
                                        <div class="flex flex-wrap items-center gap-x-2 sm:hidden">
                                            @include('sequences::components.status')
                                            @include('sequences::components.library-runs', ['display' => 'row'])
                                        </div>
                                    </div>
                                    @include('sequences::components.library-menu')
                                </div>
                            </td>
                            <td class="fi-ta-cell sm:fi-visible"><div class="fi-ta-text flex items-center">@include('sequences::components.status')</div></td>
                            <td class="fi-ta-cell sm:fi-visible max-lg:border-r-0!"><div class="fi-ta-text">@include('sequences::components.library-runs')</div></td>
                            <td class="fi-ta-cell lg:fi-visible max-xl:border-r-0!">
                                <div class="fi-ta-text flex items-center gap-2">
                                    @if ($creator)
                                        <img class="size-5 rounded-full" src="{{ $creator->profile_photo_url }}" alt="" />
                                    @endif
                                    <span class="truncate">{{ $creator?->name ?? __('sequences::sequences.former_member') }}</span>
                                </div>
                            </td>
                            <td class="fi-ta-cell xl:fi-visible"><div class="fi-ta-text">{{ $sequence->created_at->timezone(auth()->user()->effectiveTimezone())->translatedFormat(__('formats.php.date')) }}</div></td>
                        </tr>
                    @endforeach
                </tbody>
            @endforeach
        </table>
    @else
        @foreach ($groups as $heading => $listed)
            <section wire:key="group-{{ $heading }}" @if ($grouping !== '') aria-label="{{ $heading }}" @endif @class(['px-4 pb-4 lg:px-6', 'pt-4' => $loop->first])>
                @if ($grouping !== '')
                    <h2 data-sequence-group-heading class="sequence-heading mb-2">{{ $heading }}</h2>
                @endif
                <div class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,var(--container-3xs)),1fr))] gap-3">
                    @foreach ($listed as $sequence)
                        @include('sequences::components.library-card')
                    @endforeach
                </div>
            </section>
        @endforeach
    @endif

    @if ($sequences->hasPages())
        <x-filament::pagination :paginator="$sequences" @class(['px-4 pb-6 lg:px-6', 'pt-4' => $display === 'table']) />
    @endif

    @if ($sequenceId || auth()->user()->can('create', Sequence::class))
        <x-filament::modal id="sequence-draft" wire:submit.prevent="saveDraft" width="md" footer-actions-alignment="end"
            :heading="$sequenceId ? __('sequences::library.edit_details') : __('sequences::sequences.new')">
            <div class="grid gap-2 text-sm">
                <label class="font-medium" for="sequence-name">{{ __('sequences::sequences.sequence_name') }}</label>
                <x-filament::input.wrapper :valid="! $errors->has('name')">
                    <x-filament::input id="sequence-name" wire:model="name" :maxlength="Sequence::NAME_MAX_LENGTH" autofocus />
                </x-filament::input.wrapper>
                @error('name')
                    <p role="alert" class="text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror
                @if ($sequenceId)
                    <label class="mt-2 font-medium" for="sequence-description">{{ __('sequences::library.description') }}</label>
                    <x-filament::input.wrapper :valid="! $errors->has('description')">
                        <textarea id="sequence-description" wire:model="description" rows="3" maxlength="{{ Sequence::DESCRIPTION_MAX_LENGTH }}" aria-describedby="sequence-description-hint"
                            class="field-sizing-content block max-h-40 min-h-20 w-full resize-none border-0 bg-transparent px-3 py-2 text-sm focus:ring-0 focus:outline-none max-sm:text-base"></textarea>
                    </x-filament::input.wrapper>
                    <p id="sequence-description-hint" class="sequence-hint">{{ __('sequences::library.description_hint') }}</p>
                    @error('description')
                        <p role="alert" class="text-danger-600 dark:text-danger-400">{{ $message }}</p>
                    @enderror
                @endif
                @if ($conflictingName !== null)
                    <div role="alert" class="space-y-1 rounded-lg bg-gray-50 p-3 dark:bg-white/5">
                        <p>{{ __('sequences::sequences.conflict') }}</p>
                        <p class="font-medium wrap-anywhere">{{ __('sequences::sequences.current_name', ['name' => $conflictingName]) }}</p>
                    </div>
                @endif
            </div>
            <x-slot name="footerActions">
                <x-filament::button data-save-sequence type="submit" wire:target="saveDraft">
                    {{ $conflictingName !== null ? __('sequences::sequences.retry') : __($sequenceId ? 'filament/panel.tables.views.save' : 'filament/panel.phone.create') }}
                </x-filament::button>
                <x-filament::button color="gray" x-on:click="close()">{{ __('sequences::sequences.cancel') }}</x-filament::button>
            </x-slot>
        </x-filament::modal>
    @endif

    <x-filament::modal id="sequence-archive" width="md" footer-actions-alignment="end" :heading="$archiving ? __('sequences::library.archive_heading', ['name' => $archiving->name]) : ''"
        :description="__('sequences::library.archive_hint')">
        @if ($archiving?->in_progress > 0)
            <label wire:key="archive-stop-{{ $asks }}" class="flex items-start gap-2 text-sm">
                <x-filament::input.checkbox data-stop-people class="mt-0.5" />
                <span>
                    {{ trans_choice('sequences::editor.stop_people', $archiving->in_progress) }}
                    <span class="sequence-hint block">{{ __('sequences::library.archive_goes_on') }}</span>
                </span>
            </label>
        @endif
        <x-slot name="footerActions">
            <x-filament::button color="danger" data-confirm-archive wire:target="archive"
                x-on:click="$wire.archive($root.querySelector('[data-stop-people]')?.checked ?? false).then(() => document.querySelector('[data-sequence-sort]').focus(), () => {})">
                {{ __('sequences::library.archive') }}
            </x-filament::button>
            <x-filament::button color="gray" x-on:click="close()">{{ __('sequences::sequences.cancel') }}</x-filament::button>
        </x-slot>
    </x-filament::modal>

    <livewire:sequences.sharing />

    <x-filament::modal id="sequence-suppressions" width="lg" :heading="__('sequences::suppressions.title')">
        <livewire:sequences.suppressions lazy />
    </x-filament::modal>
</x-filament-panels::page>
