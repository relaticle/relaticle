@php
    $currentRecord = $getRecord();
    $visibleRecords = $getRecords($currentRecord);
    $records = $visibleRecords;
    $multiple = $isMultiple();
    $hiddenCount = $multiple ? $getHiddenCount($currentRecord) : 0;
    $entityIcon = $getEntityIcon();
@endphp

<div
    x-data="{
        records: [],
        isOpen() {
            return this.$refs.panel?._x_isShown === true;
        },
        async togglePanel() {
            if (! this.isOpen() && this.records.length === 0) {
                this.records = await $wire.callTableColumnMethod(@js($getName()), @js($getRecordKey()), 'getAllRecordsForJs') ?? [];
            }

            this.$refs.panel?.toggle(this.$refs.trigger);
        },
        closePanel() {
            this.$refs.panel?.close();
        }
    }"
    x-id="['panel']"
    x-on:keydown.esc="isOpen() && (closePanel(), $event.stopPropagation())"
    x-on:click.outside="closePanel()"
    @if ($hiddenCount > 0)
        x-ref="trigger"
        :aria-expanded="isOpen() ? 'true' : 'false'"
        aria-haspopup="menu"
        :aria-controls="$id('panel')"
        x-on:click="togglePanel()"
        x-on:keydown.enter.prevent="togglePanel()"
        x-on:keydown.space.prevent="togglePanel()"
    @endif
    class="fi-ta-text relative {{ $hiddenCount > 0 ? 'cursor-pointer' : '' }}"
>
    @if (empty($records))
        {{-- Empty: no value --}}
    @elseif ($multiple)
        {{-- Multiple records display --}}
        <div class="flex items-center gap-x-2 text-left overflow-hidden">
            @foreach ($visibleRecords as $record)
                @if ($record['url'])
                    <a
                        href="{{ $record['url'] }}"
                        @if (filled($record['provenance'])) title="{{ $record['provenance'] }}" @endif
                        x-on:click.stop
                        class="min-w-0 max-w-full text-primary-600 hover:underline dark:text-primary-400"
                    >
                        <span class="fi-record-chip inline-flex min-w-0 max-w-full items-center gap-2 align-middle">
                            @include('custom-attributes::tables.columns.partials.record-avatar', ['record' => $record])
                            <span class="truncate">{{ $record['name'] }}</span>
                        </span>
                    </a>
                @else
                    <span @if (filled($record['provenance'])) title="{{ $record['provenance'] }}" @endif class="fi-record-chip inline-flex min-w-0 max-w-full items-center gap-2 align-middle">
                        @include('custom-attributes::tables.columns.partials.record-avatar', ['record' => $record])
                        <span class="truncate">{{ $record['name'] }}</span>
                    </span>
                @endif
            @endforeach
            @if ($hiddenCount > 0)
                <span class="text-sm text-gray-400 dark:text-gray-500 whitespace-nowrap shrink-0" aria-hidden="true">+{{ $hiddenCount }}</span>
                <span class="sr-only">{{ __('custom-attributes::custom-attributes.values.more_hidden', ['count' => $hiddenCount]) }}</span>
            @endif
        </div>

        {{-- Expanded Popover - All records --}}
        @if ($hiddenCount > 0)
            <div
                x-cloak
                x-float.placement.bottom-start.flip.offset.teleport="{ offset: 4 }"
                x-transition:enter-start="opacity-0"
                x-transition:leave-end="opacity-0"
                x-ref="panel"
                data-menu-panel
                role="menu"
                :id="$id('panel')"
                aria-label="{{ __('custom-attributes::custom-attributes.values.all_records') }}"
                class="absolute z-50 w-56 rounded-menu bg-white p-1 shadow-lg ring-1 ring-gray-950/5 transition dark:bg-gray-900 dark:ring-white/10"
            >
                <div class="max-h-menu-max overflow-y-auto">
                    <template x-for="record in records" :key="record.id">
                        <div
                            role="menuitem"
                            class="flex min-h-menu-row items-center rounded-menu-item px-2 transition-colors hover:bg-gray-50 dark:hover:bg-gray-800"
                        >
                            <a
                                x-bind:href="record.url"
                                x-bind:title="record.provenance"
                                x-on:click.stop
                                class="inline-flex w-full min-w-0 items-center gap-2 rounded px-1 py-0.5 -mx-1"
                            >
                                <template x-if="record.avatarUrl">
                                    <img x-bind:src="record.avatarUrl" alt="" x-bind:class="record.avatarShape" class="h-5 w-5 shrink-0 object-cover" />
                                </template>
                                @if ($entityIcon)
                                    <template x-if="! record.avatarUrl && record.icon">
                                        <span
                                            data-record-icon
                                            x-bind:class="record.avatarShape"
                                            class="flex h-5 w-5 shrink-0 items-center justify-center bg-gray-100 text-gray-600 ring-1 ring-gray-950/5 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10"
                                        >
                                            <x-filament::icon :icon="$entityIcon" class="h-3 w-3" />
                                        </span>
                                    </template>
                                @endif
                                <span class="truncate text-sm text-gray-950 dark:text-white" x-text="record.name"></span>
                            </a>
                        </div>
                    </template>
                </div>
            </div>
        @endif
    @else
        {{-- Single record display --}}
        @php
            $record = $records[0];
        @endphp
        @if ($record['url'])
            <a
                href="{{ $record['url'] }}"
                @if (filled($record['provenance'])) title="{{ $record['provenance'] }}" @endif
                x-on:click.stop
                class="min-w-0 max-w-full text-primary-600 hover:underline dark:text-primary-400"
            >
                <span class="fi-record-chip inline-flex min-w-0 max-w-full items-center gap-2 align-middle">
                    @include('custom-attributes::tables.columns.partials.record-avatar', ['record' => $record])
                    <span class="truncate">{{ $record['name'] }}</span>
                </span>
            </a>
        @else
            <span @if (filled($record['provenance'])) title="{{ $record['provenance'] }}" @endif class="fi-record-chip inline-flex min-w-0 max-w-full items-center gap-2 align-middle">
                @include('custom-attributes::tables.columns.partials.record-avatar', ['record' => $record])
                <span class="truncate">{{ $record['name'] }}</span>
            </span>
        @endif
    @endif
</div>
