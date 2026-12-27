@php
    $urls = app(\App\Support\CanonicalRecordUrl::class);
    $isView = $favorite->record instanceof \App\Models\SavedView;
    $entity = $isView ? $favorite->record->entity : \App\Enums\CrmEntity::tryFromModel($favorite->record);
    $name = $isView ? $favorite->record->name : $favorite->record->{$entity->titleColumn()};
    $url = $isView ? $urls->savedView($favorite->record, $workspace) : $urls->build($entity, $favorite->record_id, $workspace);
    $isActive = $url !== null && $currentUrl === $url;
    $logo = $favorite->record instanceof \Filament\Models\Contracts\HasAvatar ? $favorite->record->getFilamentAvatarUrl() : null;
    $accessibleName = $name.', '.$entity->label();
    $icon = \Filament\Support\generate_icon_html($entity->icon(), attributes: new \Filament\Support\View\ComponentAttributeBag(['class' => 'fi-sidebar-item-icon']), size: \Filament\Support\Enums\IconSize::Large);
@endphp

<li
    wire:key="favorite-record-{{ $favorite->getKey() }}"
    x-sort:item="@js($favorite->getKey())"
    data-favorite-key="{{ $favorite->getKey() }}"
    data-favorite-kind="record"
    @if ($isView)
        {{-- A list switches its view without a page load, so the page says which one is open. --}}
        x-data="{ openView: document.querySelector('[data-view-id]')?.dataset.viewId }"
        x-on:view-opened.window="openView = $event.detail.id"
        x-bind:class="{ 'fi-active': openView === @js($favorite->record_id) }"
    @endif
    @class([
        'fi-sidebar-item group/favorite-item relative',
        'fi-active' => $isActive,
    ])
>
    <a
        @if ($url !== null) href="{{ $url }}" @endif
        @if ($isActive) aria-current="page" @endif
        @if ($isView) x-bind:aria-current="openView === @js($favorite->record_id) ? 'page' : null" @endif
        {{-- Not wire:navigate: it cancels mousedown, so the row could never be dragged, and it navigated on every drop. --}}
        x-on:click="
            $store.sidebar.isMobile && $store.sidebar.close()
            if ($el.hasAttribute('href') && $event.button === 0 && ! ($event.metaKey || $event.ctrlKey || $event.shiftKey || $event.altKey)) {
                $event.preventDefault()
                Livewire.navigate($el.href)
            }
        "
        aria-label="{{ $accessibleName }}"
        x-data="filamentSidebarTooltip"
        x-tooltip="getTooltip({ content: @js($accessibleName) })"
        @if ($favorite->parent_id !== null) x-bind:class="{ 'ps-7': expanded }" @endif
        class="fi-sidebar-item-btn pe-8 max-sm:pe-13 group-hover/favorite-item:bg-(--surface-sidebar-hover-bg) [@media(hover:hover)]:group-has-[[aria-haspopup=menu][aria-expanded=true]]/favorite-item:bg-(--surface-sidebar-hover-bg)"
    >
        @if ($isView)
            <span class="fi-view-tile fi-view-tile-{{ $favorite->record->type->tone() }}"><x-filament::icon :icon="$favorite->record->type->getIcon()" /></span>
        @elseif (filled($logo))
            <span x-data="{ broken: false }" class="contents">
                <img
                    src="{{ $logo }}"
                    alt=""
                    x-show="! broken"
                    x-on:error="broken = true"
                    @class([
                        'fi-sidebar-item-icon max-w-none shrink-0 object-cover ring-1 ring-gray-950/5 dark:ring-white/10',
                        'rounded-[3px]' => $entity === \App\Enums\CrmEntity::Company,
                        'rounded-full' => $entity !== \App\Enums\CrmEntity::Company,
                    ])
                />
                <span x-show="broken" style="display: none" class="contents">{{ $icon }}</span>
            </span>
        @else
            {{ $icon }}
        @endif
        <span
            x-show="expanded"
            x-transition:enter="fi-transition-enter"
            x-transition:enter-start="fi-transition-enter-start"
            x-transition:enter-end="fi-transition-enter-end"
            x-transition:leave="fi-transition-leave"
            x-transition:leave-start="fi-transition-leave-start"
            x-transition:leave-end="fi-transition-leave-end"
            title="{{ $name }}"
            class="fi-sidebar-item-label truncate"
        >
            {{ $name }}
        </span>
    </a>

    <button
        type="button"
        x-show="expanded"
        x-on:click="openMenu($el, $event.detail === 0 ? 1 : 0)"
        x-on:keydown.down.prevent="openMenu($el, 1)"
        x-on:keydown.up.prevent="openMenu($el, -1)"
        aria-label="{{ __('favorites.actions.menu', ['name' => $name]) }}"
        title="{{ __('favorites.actions.menu', ['name' => $name]) }}"
        aria-haspopup="menu"
        aria-expanded="false"
        aria-controls="{{ $menuId }}"
        class="absolute inset-y-0 end-1 my-auto flex size-6 items-center justify-center rounded-md text-gray-500 opacity-0 max-sm:size-11 transition hover:bg-gray-200/70 hover:text-gray-700 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 aria-expanded:opacity-100 group-hover/favorite-item:opacity-100 pointer-coarse:opacity-100 [@media(hover:hover)]:aria-expanded:bg-gray-200/70 [@media(hover:hover)]:aria-expanded:text-gray-700 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200 dark:[@media(hover:hover)]:aria-expanded:bg-white/10 dark:[@media(hover:hover)]:aria-expanded:text-gray-200"
    >
        {!! $menuIcons['ellipsis'] !!}
    </button>
</li>
