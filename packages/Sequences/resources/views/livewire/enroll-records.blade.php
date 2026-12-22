@use('App\Enums\CrmEntity')
@use('Relaticle\Sequences\Filament\Pages\Sequences')

@php($verdicts = [
    'start' => ['lucide-circle-check', 'text-success-700 dark:text-success-400'],
    'review' => ['lucide-circle-alert', 'text-warning-700 dark:text-warning-400'],
    'skip' => ['lucide-skip-forward', 'text-gray-600 dark:text-gray-300'],
])
<div x-data="{
    detail: false, changed: false, edited: false, trigger: null, failed: false, edits: 0, retryStart: false,
    init() {
        this.$wire.$interceptMessage(({ message, onSuccess, onFailure, onError }) => {
            const id = this.$wire.selected;
            const sent = structuredClone(Alpine.raw(this.$wire.rows[id]?.overrides));
            const edits = this.edits;
            const actions = [...message.actions].map(action => action.name);
            const restore = () => {
                this.retryStart = actions.includes('start');
                this.restoreChoices();
            };
            onFailure(restore);
            onError(restore);
            onSuccess(({ onSync, onMorphed }) => {
                this.failed = false;
                this.retryStart = false;
                if (actions.includes('remove')) onMorphed(() => this.back());
                if (actions.includes('chooseVersion')) {
                    this.changed = this.edited = false;
                    return;
                }
                if (!sent || edits === this.edits) return;
                const later = structuredClone(Alpine.raw(this.$wire.rows[id].overrides));
                onSync(() => {
                    const row = this.$wire.rows[id];
                    if (!row) return;
                    for (const [step, fields] of Object.entries(later)) {
                        for (const [field, value] of Object.entries(fields)) {
                            if (value === sent[step]?.[field]) continue;
                            row.overrides ??= {};
                            row.overrides[step] ??= {};
                            row.overrides[step][field] = value;
                        }
                    }
                });
            });
        });
    },
    restoreChoices() {
        this.failed = true;
        for (const select of this.$refs.dialog.querySelectorAll('[data-choose-version], [data-follow], [data-recipient]')) {
            select.value = select.querySelector('option[selected]').value;
        }
    },
    back() {
        this.detail = false;
        this.$nextTick(() => {
            const records = this.$refs.records;
            (records.querySelector('[data-row][aria-current=true]') ?? records.querySelector('[data-add-record]')).focus();
        });
    },
    async show(id) {
        if (! await this.$wire.select(id).then(() => true, () => false)) return;
        this.detail = true;
        this.$nextTick(() => this.$refs.back?.focus());
    },
    close() {
        if (!this.edited || confirm(@js(__('sequences::enroll.discard')))) this.$refs.dialog.close();
    },
    switchVersion(select) {
        if (this.changed && !confirm(@js(__('sequences::enroll.change')))) {
            select.value = this.$wire.versionId;
            return;
        }
        this.$wire.chooseVersion(select.value);
    },
}" x-on:click.window.capture="trigger = $event.target.closest('[data-enroll-record], [data-enroll-bulk], [data-enroll-version]') ?? trigger"
    x-on:show-enrollment.window="detail = changed = edited = false; $nextTick(() => $refs.dialog.showModal())"
    x-on:sequence-enrolled.window="
        const { sequenceId, enrollment, url, partial } = $event.detail;
        if (!partial) $refs.dialog.close();
        if (document.querySelector(`[data-sequence-editor='${sequenceId}']`)) $dispatch('show-recipients', { enrollment });
        else if (!partial) Livewire.navigate(url);
    ">
    <dialog x-ref="dialog" wire:ignore.self aria-labelledby="enrollment-heading" x-on:close="trigger?.focus()"
        closedby="none" x-on:cancel.prevent x-on:keydown.escape.stop.prevent="close()"
        class="m-auto h-dvh max-h-dvh w-full max-w-5xl overflow-hidden bg-(--surface-elevated-bg) p-0 text-sm text-gray-950 shadow-(--shadow-dialog) ring-1 ring-(--border-default) backdrop:bg-gray-950/35 open:flex open:flex-col md:h-[85dvh] md:rounded-xl md:has-[.empty-library]:h-auto md:has-[.empty-library]:max-w-md dark:text-white dark:backdrop:bg-gray-950/60">
        @if ($opened)
            <header class="flex h-12 shrink-0 items-center gap-2 border-b border-gray-200 px-4 dark:border-white/10">
                <x-filament::icon icon="lucide-send-horizontal" class="size-4 text-gray-500 dark:text-gray-400" />
                <h2 id="enrollment-heading" class="me-auto text-base leading-6 font-semibold">{{ __('sequences::enroll.heading') }}</h2>
                <x-filament::loading-indicator wire:loading class="size-4" />
                <x-filament::icon-button color="gray" size="sm" icon-size="sm" icon="lucide-x" class="m-0 -me-1.5" data-close-enrollment x-on:click="close()" :label="__('sequences::enroll.close')" />
            </header>
            <div x-cloak x-show="failed" role="alert" class="p-3">
                <x-filament::callout color="danger" icon="lucide-circle-alert" :description="__('sequences::editor.failed')">
                    <x-slot name="footer">
                        <x-filament::button size="sm" color="gray" x-bind:data-retry-start="retryStart || null" wire:loading.attr="disabled"
                            x-on:click="retryStart ? $wire.start() : $wire.$refresh()">
                            <span x-text="retryStart ? @js(__('sequences::progress.retry')) : @js(__('sequences::editor.preview'))"></span>
                        </x-filament::button>
                    </x-slot>
                </x-filament::callout>
            </div>
            @error('request')<p role="alert" class="px-4 py-2 text-warning-700 dark:text-warning-400">{{ $message }}</p>@enderror

            @if ($sequences->isEmpty())
                <x-filament::empty-state :contained="false" icon-color="gray" icon="lucide-list-ordered" heading-tag="p" :heading="__('sequences::enroll.none')" class="empty-library grid flex-1 place-content-center">
                    <x-slot name="footer">
                        <x-filament::button tag="a" color="gray" :href="Sequences::getUrl()">{{ __('sequences::sequences.title') }}</x-filament::button>
                    </x-slot>
                </x-filament::empty-state>
            @else
                <div class="flex min-h-0 flex-1 max-md:flex-col" x-bind:inert="retryStart" wire:loading.attr="inert" wire:target="start">
                    <div class="flex min-h-0 min-w-0 flex-1 flex-col" x-bind:class="!detail && 'max-md:flex-none'">
                        <button type="button" data-back-records x-ref="back" x-on:click="back()" x-bind:class="!detail && 'max-md:hidden!'" class="fi-filter-ghost fi-set mx-2 mt-2 self-start md:hidden!">
                            <x-filament::icon icon="lucide-arrow-left" /> {{ __('sequences::enroll.records') }}
                        </button>
                        <div class="grid gap-3 border-b border-gray-200 px-4 py-3 sm:grid-cols-2 dark:border-white/10">
                            <label class="min-w-0 text-xs text-gray-500 dark:text-gray-400">
                                {{ __('sequences::enroll.sequence') }}
                                <x-filament::input.wrapper inline-prefix class="mt-1">
                                    <x-slot name="prefix">
                                        <span class="grid size-5 shrink-0 place-items-center rounded-md bg-primary-50 text-primary-700 ring-1 ring-primary-200 ring-inset dark:bg-primary-500/15 dark:text-primary-300 dark:ring-primary-400/20">
                                            <x-filament::icon icon="lucide-send-horizontal" class="size-3.5" />
                                        </span>
                                    </x-slot>
                                    <x-filament::input.select inline-prefix data-choose-version x-on:change="switchVersion($el)">
                                        @if (! $sequences->contains('published_version_id', $versionId))
                                            <option value="" selected disabled>{{ __('sequences::enroll.choose') }}</option>
                                        @endif
                                        @foreach ($sequences as $sequence)
                                            <option wire:key="version-{{ $sequence->id }}" value="{{ $sequence->published_version_id }}" @selected($sequence->published_version_id === $versionId)>
                                                {{ $sequence->name }} · {{ __('sequences::editor.version', ['number' => $sequence->publishedVersion?->ordinal]) }}{{ $sequence->enabled ? '' : ' · '.__('sequences::editor.disabled') }}
                                            </option>
                                        @endforeach
                                    </x-filament::input.select>
                                </x-filament::input.wrapper>
                            </label>
                            @if ($active)
                                <div class="min-w-0" wire:key="owner-{{ $selected }}" x-bind:class="!detail && 'max-md:hidden'">
                                    <div id="enrollment-owner" class="mb-1 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::editor.owner') }}</div>
                                    <x-filament::input.wrapper>
                                    <x-filament::dropdown placement="bottom-start" width="xs" shift size :offset="6">
                                        <x-slot name="trigger">
                                            <button type="button" data-owner aria-labelledby="enrollment-owner" class="flex h-9 w-full items-center gap-1.5 px-2 text-start outline-none">
                                                @if ($active->owner)
                                                    <img class="size-4 rounded-full" src="{{ $active->owner->profile_photo_url }}" alt="" />
                                                    <span class="truncate">{{ $active->owner->name }}</span>
                                                    <span class="min-w-0 flex-1 truncate text-gray-500 dark:text-gray-400">{{ $active->owner->email }}</span>
                                                @else
                                                    <span class="me-auto truncate">{{ __('sequences::enroll.owner') }}</span>
                                                @endif
                                                <x-filament::icon icon="lucide-chevron-down" class="size-4 shrink-0 text-gray-500" />
                                            </button>
                                        </x-slot>
                                        <div class="fi-ta-views-panel" x-data="{ query: '' }" x-init="$el.closest('.fi-dropdown-panel').addEventListener('dropdown-opened', () => { query = ''; window.avoidsSearchFocus() || $nextTick(() => $refs.ownerSearch.focus()) })">
                                            <label class="fi-ta-views-search">
                                                <x-filament::icon icon="lucide-search" />
                                                <input type="search" x-ref="ownerSearch" x-model="query" x-on:keydown.arrow-down.prevent="focusMenuItem('first')" placeholder="{{ __('sequences::enroll.search_owner') }}" aria-label="{{ __('sequences::enroll.search_owner') }}" />
                                            </label>
                                            <div class="fi-ta-views-scroll" x-ref="owners">
                                                @foreach ($owners as $member)
                                                    <x-filament::dropdown.list.item data-owner-id="{{ $member->id }}" data-name="{{ mb_strtolower($member->name.' '.$member->email) }}"
                                                        x-bind:hidden="!$el.dataset.name.includes(query.trim().toLowerCase())" :aria-current="$active->owner?->is($member) ? 'true' : null"
                                                        x-on:click="changed = true; $wire.$set('rows.{{ $selected }}.ownerId', $el.dataset.ownerId)">
                                                        <span class="flex items-center gap-2">
                                                            <img class="size-menu-icon rounded-full" src="{{ $member->profile_photo_url }}" alt="" />
                                                            <span class="truncate">{{ $member->name }}</span>
                                                            <span class="min-w-0 flex-1 truncate text-gray-500 dark:text-gray-400">{{ $member->email }}</span>
                                                        </span>
                                                        @if ($active->owner?->is($member))
                                                            <x-slot name="badge"><x-filament::icon icon="lucide-check" class="fi-menu-check" /></x-slot>
                                                        @endif
                                                    </x-filament::dropdown.list.item>
                                                @endforeach
                                                <p class="fi-menu-empty" x-show="! [...$refs.owners.querySelectorAll('[data-name]')].some(row => row.dataset.name.includes(query.trim().toLowerCase()))">{{ __('sequences::enroll.no_members') }}</p>
                                            </div>
                                        </div>
                                    </x-filament::dropdown>
                                    </x-filament::input.wrapper>
                                </div>
                            @endif
                        </div>

                        <div class="contents" x-bind:class="!detail && 'max-md:hidden'">
                        @if ($active)
                            @include('sequences::components.enrollment-plan')
                        @elseif ($finished)
                            <div class="grid flex-1 place-content-center justify-items-center gap-2 p-6">
                                <x-filament::icon icon="lucide-circle-check" class="size-6 text-success-600 dark:text-success-400" />
                                {{ __('sequences::progress.recipients') }} · {{ $included }}
                            </div>
                        @else
                            <x-filament::empty-state :contained="false" icon-color="gray" icon="lucide-calendar-clock" heading-tag="p" data-plan-empty class="grid flex-1 place-content-center"
                                :heading="__($previews === [] ? 'sequences::enroll.preview' : 'sequences::enroll.empty')" />
                        @endif
                        </div>
                    </div>
                    <aside x-ref="records" x-bind:class="detail && 'max-md:hidden'" class="flex w-full flex-col gap-1 overflow-y-auto border-gray-200 max-md:min-h-0 max-md:flex-1 md:border-s bg-gray-50/60 p-2 md:w-80 dark:border-white/10 dark:bg-white/3">
                        <x-filament::input.wrapper prefix-icon="lucide-plus" class="mb-1 shrink-0">
                            <x-filament::input type="search" data-add-record wire:model.live.debounce.250ms="search" autofocus maxlength="255"
                                :placeholder="__('sequences::enroll.add')" :aria-label="__('sequences::enroll.add')"
                                class="placeholder:text-gray-500! dark:placeholder:text-gray-400! [&::-webkit-search-cancel-button]:appearance-none" />
                        </x-filament::input.wrapper>
                        @foreach ($matches as $type => $records)
                            @foreach ($records as $id => $name)
                                <button type="button" data-result="{{ $id }}" wire:key="result-{{ $id }}" wire:click="add('{{ $type }}', '{{ $id }}')"
                                    title="{{ $name }}" class="flex min-h-menu-row items-center gap-2 rounded-menu-item px-2 text-start hover:bg-gray-100 dark:hover:bg-white/5">
                                    <x-filament::icon :icon="CrmEntity::from($type)->icon()" class="size-menu-icon shrink-0" />
                                    <span class="truncate">{{ $name }}</span>
                                    <x-filament::icon icon="lucide-plus" class="ms-auto size-menu-icon shrink-0" />
                                </button>
                            @endforeach
                        @endforeach
                        @foreach ($previews as $id => $row)
                            @continue(filled($search) && ! Str::contains($row->name.' '.implode(' ', $row->addresses), trim($search), ignoreCase: true))
                            @if (isset($completed[$id]))
                                <div wire:key="result-row-{{ $id }}" role="status" class="flex items-center gap-2 rounded-lg px-2 py-2">
                                    <x-filament::icon :icon="match ($completed[$id]) { 'started' => 'lucide-circle-check', 'pending' => 'lucide-circle-alert', default => 'lucide-skip-forward' }" class="size-4 shrink-0" />
                                    <span class="me-auto truncate font-medium" title="{{ $row->name }}">{{ $row->name }}</span>
                                    <span class="text-xs text-gray-600 dark:text-gray-300">{{ $completed[$id] === 'skip' ? __('sequences::enroll.skip') : __('sequences::progress.'.$completed[$id]) }}</span>
                                </div>
                                @continue
                            @endif
                            <div wire:key="record-{{ $id }}" @class(['relative flex shrink-0 flex-wrap items-center gap-x-1 rounded-lg px-2 py-1.5 hover:bg-gray-100 dark:hover:bg-white/5', 'bg-white shadow-xs ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-white/10' => $selected === $id])>
                                @if ($row->recipient?->getFilamentAvatarUrl())
                                    <x-filament::avatar :src="$row->recipient->getFilamentAvatarUrl()" alt="" size="sm" />
                                @else
                                    <span class="grid size-6 shrink-0 place-content-center rounded-full bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-200">
                                        <x-filament::icon :icon="CrmEntity::from($sources[$id])->icon()" class="size-4" />
                                    </span>
                                @endif
                                <div class="min-w-0 flex-1 ps-1">
                                    <button type="button" data-row="{{ $id }}" @if ($selected === $id) aria-current="true" @endif
                                        x-on:click="show('{{ $id }}')" class="block w-full truncate text-start font-medium after:absolute after:inset-0 after:rounded-lg focus-visible:after:ring-2 focus-visible:after:ring-primary-500" title="{{ $row->name }}">{{ $row->name }}</button>
                                    @if ($row->addresses || filled($rows[$id]['address'] ?? null))
                                        <x-filament::dropdown wire:key="addresses-{{ $id }}" placement="bottom-start" width="3xs" shift size :offset="4">
                                            <x-slot name="trigger">
                                                <button type="button" data-address="{{ $id }}" class="relative flex max-w-full items-center gap-1 rounded text-xs text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/10">
                                                    <span class="truncate">{{ $row->address ?? __('sequences::enroll.choose_address') }}</span>
                                                    <x-filament::icon icon="lucide-chevron-down" class="size-3 shrink-0" />
                                                </button>
                                            </x-slot>
                                            <div class="fi-dropdown-list">
                                                @foreach ([...$row->addresses, ''] as $address)
                                                    <x-filament::dropdown.list.item wire:key="email-{{ $id }}-{{ $loop->index }}" data-option="{{ $address }}" x-on:click="changed = true; $wire.$set('rows.{{ $id }}.address', $el.dataset.option)">
                                                        <span class="block truncate">{{ $address ?: __('sequences::enroll.address') }}</span>
                                                        @if ($rows[$id]['address'] === $address)
                                                            <x-slot name="badge"><x-filament::icon icon="lucide-check" class="fi-menu-check" /></x-slot>
                                                        @endif
                                                    </x-filament::dropdown.list.item>
                                                @endforeach
                                            </div>
                                        </x-filament::dropdown>
                                    @else
                                        <span class="block truncate text-xs text-gray-500 dark:text-gray-400">{{ match (true) {
                                            $row->recipient && $row->recipient->id !== $id => $row->people[$row->recipient->id],
                                            $row->people && ! $row->recipient && ! $row->reasons => __('sequences::enroll.optional'),
                                            default => CrmEntity::from($sources[$id])->label(),
                                        } }}</span>
                                    @endif
                                </div>
                                @php($verdict = $row->disposition())
                                <span @class(['flex shrink-0 items-center gap-1 self-start pt-0.5 text-xs font-medium', $verdicts[$verdict][1]])>
                                    <x-filament::icon :icon="$verdicts[$verdict][0]" class="size-3.5" />{{ __('sequences::enroll.'.$verdict) }}
                                </span>
                                <x-filament::icon-button color="gray" size="sm" icon-size="sm" icon="lucide-x" class="m-0 -mt-1 -me-1 self-start" data-remove="{{ $id }}" wire:click="remove('{{ $id }}')" :label="__('sequences::enroll.remove', ['name' => $row->name])" />
                                @if ($note = $row->reasons[0] ?? $row->notices[0] ?? match (true) {
                                    $row->duplicate => __('sequences::progress.existing'),
                                    $row->overlap => __('sequences::progress.overlap'),
                                    $sendsMail && $row->address === null => __('sequences::enroll.held_without_address'),
                                    default => null,
                                })
                                    <p data-row-note class="line-clamp-2 w-full ps-8 text-xs text-warning-700 dark:text-warning-400" title="{{ implode(' ', [...$row->reasons, ...$row->notices]) ?: $note }}">{{ $note }}</p>
                                @endif
                            </div>
                        @endforeach
                        <p class="hidden p-3 text-center text-xs text-gray-500 nth-2:block dark:text-gray-400">{{ filled($search) ? __('sequences::enroll.no_results') : __('sequences::enroll.empty') }}</p>
                    </aside>
                </div>
                <footer class="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-2 border-t border-gray-200 px-4 py-3 text-xs dark:border-white/10">
                    <div class="me-auto flex flex-wrap items-center gap-3 font-medium" role="status">
                        @if ($included && ! $finished)
                            <span>{{ __('sequences::progress.recipients') }} {{ $included }}</span>
                        @endif
                        @unless ($finished)
                            @foreach ($verdicts as $key => [$icon, $tone])
                                <span @class(['flex items-center gap-1', ($counts[$key] ?? 0) ? $tone : 'text-gray-500 dark:text-gray-400']) wire:key="total-{{ $key }}"><x-filament::icon :icon="$icon" class="size-3.5" />{{ __('sequences::enroll.'.$key) }} {{ $counts[$key] ?? 0 }}</span>
                            @endforeach
                        @endunless
                    </div>
                    @unless ($finished)
                        <x-filament::button size="sm" color="gray" data-cancel-enrollment x-on:click="close()">{{ __('sequences::sequences.cancel') }}</x-filament::button>
                    @endunless
                    <x-filament::button data-start size="sm" wire:click="start" wire:loading.attr="disabled" x-show="!failed" :disabled="! $finished && ! $ready">
                        {{ match (true) {
                            $finished => __('sequences::progress.recipients'),
                            $ready && $waiting => __('sequences::progress.submit_some', ['count' => $ready, 'total' => $ready + $waiting]),
                            default => __('sequences::progress.submit'),
                        } }}
                    </x-filament::button>
                </footer>
            @endif
        @endif
    </dialog>
</div>
