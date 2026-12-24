@use('App\Enums\CrmEntity')
@use('Relaticle\Sequences\Filament\Pages\Sequences')

@php($verdicts = [
    'start' => ['lucide-circle-check', 'success', 'text-success-700 dark:text-success-400'],
    'review' => ['lucide-circle-alert', 'warning', 'text-warning-700 dark:text-warning-400'],
    'skip' => ['lucide-skip-forward', 'gray', 'text-gray-600 dark:text-gray-300'],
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
            <header class="sequence-gutter flex min-h-14 shrink-0 flex-wrap items-center gap-2 border-b border-gray-200 py-2 dark:border-white/10">
                <button type="button" data-back-records x-ref="back" x-on:click="back()" x-show="detail" x-cloak x-bind:inert="retryStart" wire:loading.attr="inert" wire:target="start"
                    class="sequence-tool -ms-1.5 md:hidden!" aria-label="{{ __('sequences::enroll.records') }}">
                    <x-filament::icon icon="lucide-arrow-left" />
                </button>
                <span x-bind:class="detail && 'max-md:hidden'" class="sequence-marker">
                    <x-filament::icon icon="lucide-send-horizontal" class="size-3.5" />
                </span>
                <h2 id="enrollment-heading" class="me-auto text-base leading-6 font-semibold">{{ __('sequences::enroll.heading') }}</h2>
                @if ($sequences->isNotEmpty())
                    <x-filament::input.wrapper class="max-md:order-last max-md:basis-full md:w-80" x-bind:class="detail && 'max-md:hidden'" x-bind:inert="retryStart" wire:loading.attr="inert" wire:target="start">
                        <x-filament::input.select data-choose-version :aria-label="__('sequences::enroll.sequence')" x-on:change="switchVersion($el)">
                            @if (! $sequences->contains('published_version_id', $versionId))
                                <option value="" selected disabled>{{ __('sequences::enroll.choose') }}</option>
                            @endif
                            @foreach ($sequences as $sequence)
                                <option wire:key="version-{{ $sequence->id }}" value="{{ $sequence->published_version_id }}" @selected($sequence->published_version_id === $versionId)>
                                    {{ $sequence->enabled ? '' : __('sequences::editor.off').' · ' }}{{ $sequence->name }} · {{ __('sequences::editor.version', ['number' => $sequence->publishedVersion?->ordinal]) }}
                                </option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                @endif
                <x-filament::loading-indicator wire:loading class="size-4" />
                <x-filament::icon-button color="gray" size="sm" icon-size="sm" icon="lucide-x" class="m-0 -me-1.5" data-close-enrollment x-on:click="close()" :label="__('sequences::enroll.close')" />
            </header>
            <div x-cloak x-show="failed" role="alert" class="sequence-gutter py-4">
                <x-filament::callout color="danger" icon="lucide-circle-alert" :description="__('sequences::editor.failed')">
                    <x-slot name="footer">
                        <x-filament::button size="sm" color="gray" x-bind:data-retry-start="retryStart || null" wire:loading.attr="disabled"
                            x-on:click="retryStart ? $wire.start() : $wire.$refresh()">
                            <span x-text="retryStart ? @js(__('sequences::progress.retry')) : @js(__('sequences::editor.preview'))"></span>
                        </x-filament::button>
                    </x-slot>
                </x-filament::callout>
            </div>
            @error('request')<p role="alert" class="sequence-gutter pt-4 text-warning-700 dark:text-warning-400">{{ $message }}</p>@enderror

            @if ($sequences->isEmpty())
                <x-filament::empty-state :contained="false" icon-color="gray" icon="lucide-list-ordered" heading-tag="p" :heading="__('sequences::enroll.none')" class="empty-library grid flex-1 place-content-center">
                    <x-slot name="footer">
                        <x-filament::button tag="a" color="gray" :href="Sequences::getUrl()">{{ __('sequences::sequences.title') }}</x-filament::button>
                    </x-slot>
                </x-filament::empty-state>
            @else
                <div class="flex min-h-0 flex-1 max-md:flex-col" x-bind:inert="retryStart" wire:loading.attr="inert" wire:target="start">
                    <aside x-ref="records" aria-label="{{ __('sequences::enroll.records') }}" x-bind:class="detail && 'max-md:hidden'" class="flex min-h-0 w-full flex-col border-gray-200 max-md:flex-1 md:w-80 md:shrink-0 md:border-e lg:w-88 dark:border-white/10">
                        <label class="sequence-gutter flex h-14 shrink-0 items-center gap-2 border-b border-gray-200 has-[input:focus-visible]:ring-2 has-[input:focus-visible]:ring-primary-500 has-[input:focus-visible]:ring-inset dark:border-white/10">
                            <x-filament::icon icon="lucide-search" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />
                            <input type="search" data-add-record wire:model.live.debounce.250ms="search" autofocus maxlength="255"
                                placeholder="{{ __('sequences::enroll.add') }}" aria-label="{{ __('sequences::enroll.add') }}"
                                class="h-8 min-w-0 flex-1 border-0 bg-transparent p-0 text-sm placeholder:text-gray-500 focus:ring-0 focus:outline-none dark:placeholder:text-gray-400 [&::-webkit-search-cancel-button]:appearance-none" />
                        </label>
                        <div class="min-h-0 flex-1 overflow-y-auto">
                            @foreach ($matches as $type => $records)
                                @foreach ($records as $id => $name)
                                    <button type="button" data-result="{{ $id }}" wire:key="result-{{ $id }}" wire:click="add('{{ $type }}', '{{ $id }}')"
                                        title="{{ $name }}" class="sequence-gutter flex min-h-10 w-full items-center gap-3 border-b border-gray-100 bg-primary-50/40 text-start hover:bg-primary-50 focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:outline-none focus-visible:ring-inset dark:border-white/10 dark:bg-primary-500/5 dark:hover:bg-primary-500/10">
                                        <span class="grid w-7 shrink-0 place-content-center text-gray-500 dark:text-gray-400"><x-filament::icon :icon="CrmEntity::from($type)->icon()" class="size-menu-icon" /></span>
                                        <span class="truncate">{{ $name }}</span>
                                        <x-filament::icon icon="lucide-plus" class="ms-auto size-menu-icon shrink-0 text-primary-600 dark:text-primary-400" />
                                    </button>
                                @endforeach
                            @endforeach
                            @foreach ($previews as $id => $row)
                                @continue(filled($search) && ! Str::contains($row->name.' '.implode(' ', $row->addresses), trim($search), ignoreCase: true))
                                @if (isset($completed[$id]))
                                    <div wire:key="result-row-{{ $id }}" role="status" class="sequence-gutter flex min-h-14 items-center gap-3 border-b border-gray-100 dark:border-white/10">
                                        <span class="grid w-7 shrink-0 place-content-center"><x-filament::icon :icon="match ($completed[$id]) { 'started' => 'lucide-circle-check', 'pending' => 'lucide-circle-alert', default => 'lucide-skip-forward' }"
                                            @class(['size-4', 'text-success-600 dark:text-success-400' => $completed[$id] === 'started', 'text-warning-600 dark:text-warning-400' => $completed[$id] === 'pending', 'text-gray-500 dark:text-gray-400' => $completed[$id] === 'skip']) /></span>
                                        <span class="me-auto truncate font-medium" title="{{ $row->name }}">{{ $row->name }}</span>
                                        <span class="shrink-0 text-xs text-gray-600 dark:text-gray-300">{{ $completed[$id] === 'skip' ? __('sequences::enroll.verdicts.skip') : __('sequences::progress.'.$completed[$id]) }}</span>
                                    </div>
                                    @continue
                                @endif
                                @php($verdict = $row->disposition())
                                <div wire:key="record-{{ $id }}" @class(['relative flex items-start gap-3 border-b border-gray-100 py-3 ps-4 pe-2 md:ps-6 md:pe-3 dark:border-white/10', 'bg-gray-100/70 dark:bg-white/10' => $selected === $id, 'hover:bg-gray-50 dark:hover:bg-white/5' => $selected !== $id])>
                                    @if ($row->recipient?->getFilamentAvatarUrl())
                                        <x-filament::avatar :src="$row->recipient->getFilamentAvatarUrl()" alt="" size="size-7" />
                                    @else
                                        <span class="grid size-7 shrink-0 place-content-center rounded-full bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                            <x-filament::icon :icon="CrmEntity::from($sources[$id])->icon()" class="size-4" />
                                        </span>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-1">
                                            <button type="button" data-row="{{ $id }}" @if ($selected === $id) aria-current="true" @endif
                                                x-on:click="show('{{ $id }}')" class="min-w-0 flex-1 truncate text-start font-medium after:absolute after:inset-0 focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-primary-500 focus-visible:after:ring-inset" title="{{ $row->name }}">{{ $row->name }}</button>
                                            <x-filament::icon-button color="gray" size="sm" icon-size="sm" icon="lucide-x" class="relative m-0 -my-1.5" data-remove="{{ $id }}" wire:click="remove('{{ $id }}')" :label="__('sequences::enroll.remove', ['name' => $row->name])" />
                                        </div>
                                        @if ($row->addresses || filled($rows[$id]['address'] ?? null))
                                            <x-filament::dropdown wire:key="addresses-{{ $id }}" placement="bottom-start" width="3xs" shift size :offset="4">
                                                <x-slot name="trigger">
                                                    <button type="button" data-address="{{ $id }}" class="relative -mx-1 flex max-w-full items-center gap-1 rounded px-1 text-xs text-gray-600 hover:bg-gray-200/60 focus-visible:outline-2 focus-visible:outline-primary-500 pointer-coarse:min-h-7 dark:text-gray-300 dark:hover:bg-white/10">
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
                                            <span class="sequence-hint block truncate">{{ match (true) {
                                                $row->recipient && $row->recipient->id !== $id => $row->people[$row->recipient->id],
                                                $row->people && ! $row->recipient && ! $row->reasons => __('sequences::enroll.optional'),
                                                default => CrmEntity::from($sources[$id])->label(),
                                            } }}</span>
                                        @endif
                                        <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <x-filament::badge size="sm" :color="$verdicts[$verdict][1]" :icon="$verdicts[$verdict][0]" class="shrink-0">{{ __('sequences::enroll.verdicts.'.$verdict) }}</x-filament::badge>
                                            @if ($note = $row->reasons[0] ?? $row->notices[0] ?? match (true) {
                                                $row->duplicate => __('sequences::progress.existing'),
                                                $row->overlap => __('sequences::progress.overlap'),
                                                $sendsMail && $row->address === null => __('sequences::enroll.held_without_address'),
                                                default => null,
                                            })
                                                <p data-row-note class="line-clamp-2 min-w-0 flex-1 basis-32 text-xs text-gray-600 dark:text-gray-300" title="{{ implode(' ', [...$row->reasons, ...$row->notices]) ?: $note }}">{{ $note }}</p>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                            <p class="sequence-hint hidden p-6 text-center only:block">{{ filled($search) ? __('sequences::enroll.no_results') : __('sequences::enroll.empty') }}</p>
                        </div>
                    </aside>
                    <section class="flex min-h-0 min-w-0 flex-1 flex-col" x-bind:class="!detail && 'max-md:hidden'">
                        @if ($active)
                            @include('sequences::components.enrollment-plan')
                        @elseif ($finished)
                            <div class="grid flex-1 place-content-center justify-items-center gap-2 p-6 font-medium">
                                <x-filament::icon icon="lucide-circle-check" class="size-6 text-success-600 dark:text-success-400" />
                                {{ __('sequences::progress.recipients') }} · {{ $included }}
                            </div>
                        @else
                            <x-filament::empty-state :contained="false" icon-color="gray" icon="lucide-calendar-clock" heading-tag="p" data-plan-empty class="grid flex-1 place-content-center"
                                :heading="__($previews === [] ? 'sequences::enroll.preview' : 'sequences::enroll.empty')" />
                        @endif
                    </section>
                </div>
                <footer class="sequence-gutter flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-gray-200 py-3 text-xs dark:border-white/10">
                    <div class="me-auto flex flex-wrap items-center gap-x-3 gap-y-1 font-medium tabular-nums max-sm:basis-full" role="status">
                        @if ($included && ! $finished)
                            <span>{{ __('sequences::progress.recipients') }} {{ $included }}</span>
                        @endif
                        @unless ($finished)
                            @foreach (array_intersect_key($verdicts, $counts->all()) as $key => [$icon, , $tone])
                                <span class="flex items-center gap-1 {{ $tone }}" wire:key="total-{{ $key }}"><x-filament::icon :icon="$icon" class="size-3.5" />{{ trans_choice('sequences::enroll.totals.'.$key, $counts[$key]) }}</span>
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
