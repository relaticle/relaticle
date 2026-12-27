{{-- The board on a phone. It reads the columns Flowforge already loaded, and Flowforge draws them from 640px up. --}}
@use('Illuminate\Support\Js')
@use('Relaticle\Flowforge\Support\ColorResolver')
@php
    $facts = $this->phoneStageFacts();
    $stages = collect($columns)->map(fn (array $column): array => [
        'id' => (string) $column['id'],
        'name' => strip_tags((string) $column['label']),
        'dot' => ColorResolver::dotStyle($column['color'] ?? null),
    ]);
    $unloaded = array_values(array_map(strval(...), array_keys(array_filter($columns, fn (array $column): bool => $column['isCollapsed']))));
    $sections = $config['grouping'] === null
        ? array_map(fn (array $column): array => [
            'key' => (string) $column['id'],
            'name' => $stages[$column['id']]['name'],
            'dot' => $stages[$column['id']]['dot'],
            'avatar' => null,
            'sum' => $facts['sums'][$column['id']] ?? null,
            'total' => $column['total'],
            'folded' => in_array((string) $column['id'], $facts['closed'], true),
            'unloaded' => $column['isCollapsed'] ? [(string) $column['id']] : [],
            'items' => array_map(fn (array $item): array => [$item, null], $column['items']),
            'load' => '$wire.loadMoreItems('.Js::from((string) $column['id']).')',
            'menu' => ! $column['isCollapsed'],
        ], array_values($columns))
        : array_map(function (array $lane) use ($stages, $unloaded): array {
            $cells = collect($lane['cells']);
            $short = $cells->filter(fn (array $cell, string $id): bool => ! in_array($id, $unloaded, true) && $cell['total'] > count($cell['items']))->keys();

            return [
                'key' => 'lane:'.$lane['id'],
                'name' => (string) $lane['label'],
                'dot' => ColorResolver::dotStyle($lane['color'] ?? null),
                'avatar' => $lane['avatar'],
                'sum' => null,
                'total' => $lane['total'],
                'folded' => false,
                'unloaded' => $cells->filter(fn (array $cell, string $id): bool => $cell['total'] > 0 && in_array($id, $unloaded, true))->keys()->map(strval(...))->all(),
                'items' => $cells->flatMap(fn (array $cell, string $id): array => array_map(fn (array $item): array => [$item, $stages[$id]], $cell['items']))->all(),
                'load' => $short->map(fn (string $id): string => '$wire.loadMoreItems('.Js::from($id).', null, '.Js::from((string) $lane['id']).')')->join('; '),
                'menu' => false,
            ];
        }, $lanes);
@endphp

<div
    class="fi-phone-board"
    x-data="phoneBoard"
    data-unloaded="{{ json_encode($unloaded) }}"
    x-on:phone-fold.window="foldAll($event.detail)"
    x-on:keydown.escape.window="row && close()"
>
    @foreach ($sections as $section)
        @php
            $key = Js::from($section['key']);
            $isOpen = "isOpen({$key}, ".Js::from($section['folded'] || $section['unloaded'] !== [] && $config['grouping'] === null).')';
            $loaded = count($section['items']);
            $isCut = $section['total'] > 6;
        @endphp

        <section class="fi-phone-stage" wire:key="phone-section-{{ $section['key'] }}" data-phone-section="{{ $section['key'] }}">
            <div class="fi-phone-stage-header">
                <h2 class="fi-phone-stage-heading">
                    <button
                        type="button"
                        class="fi-phone-stage-toggle"
                        x-on:click="toggle({{ $key }}, {{ $isOpen }}, {{ Js::from($config['grouping'] === null ? $section['unloaded'] : []) }})"
                        x-bind:aria-expanded="({{ $isOpen }}).toString()"
                        @disabled($section['total'] === 0)
                    >
                        @if ($section['avatar'])
                            <img src="{{ $section['avatar'] }}" alt="" class="fi-phone-stage-avatar" />
                        @elseif ($section['dot'])
                            <span class="fi-phone-stage-dot" style="{{ $section['dot'] }}"></span>
                        @endif
                        <span class="fi-phone-stage-name">{{ $section['name'] }}</span>
                        <span class="fi-phone-stage-count">{{ $section['total'] }}</span>
                        @if ($section['total'] > 0)
                            <x-filament::icon icon="lucide-chevron-down" class="fi-phone-stage-chevron" />
                        @endif
                        @if ($section['sum'])
                            <span class="fi-phone-stage-sum">{{ $section['sum'] }}</span>
                        @endif
                    </button>
                </h2>

                @if ($section['menu'])
                    <button
                        type="button"
                        class="fi-phone-deal-more"
                        aria-haspopup="dialog"
                        aria-label="{{ __('filament/pages/boards.view_settings.stage_actions', ['stage' => $section['name']]) }}"
                        x-on:click="openPhoneSheet(`.ff-board [data-column-root='${CSS.escape({{ $key }})}'] .ff-column-menu`, $el)"
                    >
                        <x-filament::icon icon="lucide-ellipsis" />
                    </button>
                @endif
            </div>

            @if ($section['total'] > 0)
                <div class="fi-phone-stage-rows" x-show="{{ $isOpen }}" @if ($section['folded']) x-cloak @endif @if ($isCut) x-bind:data-cut="! all[{{ $key }}]" @endif>
                    @foreach ($section['items'] as [$item, $stage])
                        @include('filament.app.phone-board-row')
                    @endforeach

                    @if ($isCut || $section['unloaded'] !== [])
                        <button type="button" class="fi-phone-show-all" x-show="! all[{{ $key }}]" x-on:click="showAll({{ $key }}, {{ Js::from($section['unloaded']) }})">
                            {{ __('filament/pages/boards.phone.show_all', ['count' => \Illuminate\Support\Number::format($section['total'])]) }}
                        </button>
                    @endif

                    @if ($loaded < $section['total'] && filled($section['load']))
                        <button
                            type="button"
                            class="fi-phone-show-all"
                            wire:key="phone-more-{{ $section['key'] }}-{{ $loaded }}"
                            x-show="all[{{ $key }}]"
                            x-intersect.once.margin.300px="{{ $section['load'] }}"
                            x-on:click="{{ $section['load'] }}"
                        >
                            {{ __('filament/pages/boards.phone.more') }}
                        </button>
                    @endif
                </div>
            @endif
        </section>
    @endforeach

    @if ($hasMoreLanes)
        <button type="button" class="fi-phone-show-all" wire:click="loadMoreLanes">{{ __('filament/pages/boards.phone.more_lanes') }}</button>
    @endif

    @if ($config['grouping'] === null && $config['canAddColumns'])
        <form class="fi-phone-add-stage" x-on:submit.prevent="$wire.addBoardColumn($refs.stageName.value).then(() => $root.querySelector('[data-stage-error]') || ($refs.stageName.value = ''))">
            <x-filament::icon icon="lucide-plus" />
            <input
                type="text"
                x-ref="stageName"
                maxlength="255"
                autocomplete="off"
                enterkeyhint="done"
                placeholder="{{ $config['addColumnLabel'] }}"
                aria-label="{{ $config['addColumnPlaceholder'] }}"
            />
            <button type="submit" class="fi-phone-text-btn">{{ __('filament/pages/boards.phone.add') }}</button>
        </form>
        @error('boardNewColumn')
            <p class="fi-phone-add-stage-error" role="alert" data-stage-error>{{ $message }}</p>
        @enderror
    @endif

    <template x-if="row">
        <div class="fi-filter-pop" data-sheet data-open="true" role="dialog" aria-modal="true" x-bind:aria-label="row.title" x-trap="true">
            @include('filament.app.sheet-bar', ['heading' => 'row.title'])

            <template x-if="row.canUpdate">
                <div>
                    <p class="fi-phone-hint">{{ __('filament/pages/boards.move_to.label') }}</p>

                    @foreach ($stages as $stage)
                        <button
                            type="button"
                            class="fi-filter-item"
                            data-move-to="{{ $stage['id'] }}"
                            x-bind:disabled="row.column === {{ Js::from($stage['id']) }}"
                            x-on:click="move({{ Js::from($stage['id']) }})"
                        >
                            <span class="fi-phone-stage-dot" @if ($stage['dot']) style="{{ $stage['dot'] }}" @endif></span>
                            <span class="min-w-0 truncate">{{ $stage['name'] }}</span>
                            <template x-if="row.column === {{ Js::from($stage['id']) }}">
                                <x-filament::icon icon="lucide-check" class="fi-menu-check" />
                            </template>
                        </button>
                    @endforeach

                    <button type="button" class="fi-filter-item fi-phone-divided" data-row-action="edit" x-on:click="act('edit')">
                        <x-filament::icon icon="lucide-square-pen" />
                        <span>{{ __('filament/pages/boards.opportunities.actions.edit') }}</span>
                    </button>
                </div>
            </template>

            <template x-if="row.canDelete">
                <button type="button" class="fi-filter-item text-danger-600! dark:text-danger-400!" data-row-action="delete" x-on:click="act('delete')">
                    <x-filament::icon icon="lucide-trash" />
                    <span>{{ __('filament/pages/boards.opportunities.actions.delete') }}</span>
                </button>
            </template>
        </div>
    </template>
</div>
