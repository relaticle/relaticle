{{-- Everything a list can do besides its records, one line each. A line swaps this sheet for the next one, which has a way back. --}}
@php
    $isTable = $this instanceof \Filament\Resources\Pages\ListRecords;
    $transfers = collect($this->getCachedHeaderActions())
        ->first(fn (\Filament\Actions\Action | \Filament\Actions\ActionGroup $action): bool => $action instanceof \App\Filament\Actions\ImportExportActionGroup && $action->isVisible());
    $layouts = $this->viewSwitcherLayouts();
    $isBoard = $this instanceof \App\Contracts\OrdersBoardStages;
    $ascending = __('filament/panel.tables.filters.sort_ascending');
    $descending = __('filament/panel.tables.filters.sort_descending');
@endphp

<div class="fi-filter-part sm:hidden" x-on:phone-tools.window="openTools($event.detail)">
    <template x-if="isOpen('tools', 'main')">
        <div class="fi-filter-pop" data-pop data-sheet x-bind:data-open="isOpen('tools', 'main')" role="dialog" aria-label="{{ __('filament/panel.phone.tools') }}" x-on:keydown="navigate($event)">
            @include('filament.app.sheet-bar', ['title' => __('filament/panel.phone.tools')])

            @if (count($layouts) > 1)
                <div class="fi-phone-layouts" role="group" aria-label="{{ __('filament/pages/boards.phone.layout') }}">
                    @foreach ($layouts as $layout)
                        <a {{ \Filament\Support\generate_href_html($layout['url']) }} class="fi-phone-layout" data-pop-item @if ($layout['active']) aria-current="page" @endif>{{ $layout['label'] }}</a>
                    @endforeach
                </div>
            @endif

            <button type="button" class="fi-filter-item" data-pop-item data-tool="filter" x-on:click="step('add', 'field')">
                <x-filament::icon icon="lucide-list-filter" />
                <span>{{ __('filament/panel.tables.filters.add') }}</span>
                <span class="fi-filter-item-value" x-text="filterCount() || ''"></span>
                <x-filament::icon icon="lucide-chevron-right" />
            </button>

            <button type="button" class="fi-filter-item" data-pop-item data-tool="sort" x-show="sortable.length > 0" x-on:click="step('sort', 'main')">
                <x-filament::icon icon="lucide-arrow-down-wide-narrow" />
                <span>{{ __('filament/panel.tables.filters.sort') }}</span>
                <span class="fi-filter-item-value" x-text="sorts[0] ? `${sorts[0].label}, ${sorts[0].direction === 'asc' ? @js($ascending) : @js($descending)}` : ''"></span>
                <x-filament::icon icon="lucide-chevron-right" />
            </button>

            <button type="button" class="fi-filter-item" data-pop-item data-tool="group" x-show="groups.length > 0" x-on:click="step('group', 'main')">
                <x-filament::icon icon="lucide-layers" />
                <span>{{ __('filament/panel.tables.filters.group') }}</span>
                <span class="fi-filter-item-value" x-text="grouping?.label ?? ''"></span>
                <x-filament::icon icon="lucide-chevron-right" />
            </button>

            <button type="button" class="fi-filter-item" data-pop-item data-tool="fields" x-on:click="leaveFor('.fi-view-settings')">
                <x-filament::icon icon="lucide-rows-3" />
                <span>{{ $isTable ? __('filament/panel.phone.fields') : __('filament/panel.tables.views.settings') }}</span>
                <x-filament::icon icon="lucide-chevron-right" class="ms-auto" />
            </button>

            @if ($isBoard)
                {{-- Livewire leaves this sheet as it was, so the size in use is read from the board when the sheet opens. --}}
                @foreach (\App\Enums\BoardCardSize::cases() as $size)
                    <template x-if="document.querySelector('.fi-board-header').dataset.boardCardSize !== '{{ $size->value }}'">
                        <button type="button" class="fi-filter-item" data-pop-item data-tool="card-size" x-on:click="close(false); $wire.setBoardCardSize('{{ $size->value }}')">
                            <x-filament::icon :icon="$size->icon()" />
                            <span>{{ $size->label() }}</span>
                        </button>
                    </template>
                @endforeach

                @foreach (['fold' => 'lucide-chevrons-down-up', 'unfold' => 'lucide-chevrons-up-down'] as $fold => $icon)
                    <button type="button" class="fi-filter-item" data-pop-item data-tool="{{ $fold }}" x-on:click="close(false); $dispatch('phone-fold', {{ $fold === 'fold' ? 'true' : 'false' }})">
                        <x-filament::icon :icon="$icon" />
                        <span>{{ __("filament/pages/boards.phone.{$fold}") }}</span>
                    </button>
                @endforeach
            @endif

            @if ($isTable)
                <button type="button" class="fi-filter-item" data-pop-item data-tool="select" x-on:click="close(false); phoneSelection.start()">
                    <x-filament::icon icon="lucide-circle-check" />
                    <span>{{ __('filament/panel.phone.select', ['records' => \Illuminate\Support\Str::lower(static::getResource()::getPluralModelLabel())]) }}</span>
                </button>
            @endif

            @if ($transfers)
                <button type="button" class="fi-filter-item" data-pop-item data-tool="transfer" x-on:click="leaveFor(':is(.fi-header-actions-ctn, .fi-board-header-actions) .fi-dropdown')">
                    <x-filament::icon icon="lucide-arrow-up-down" />
                    <span>{{ $transfers->getLabel() }}</span>
                    <x-filament::icon icon="lucide-chevron-right" class="ms-auto" />
                </button>
            @endif
        </div>
    </template>
</div>
