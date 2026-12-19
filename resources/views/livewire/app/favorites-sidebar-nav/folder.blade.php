@php
    $folderKey = 'favorites-folder:'.$folder->getKey();
    $itemsId = 'favorites-folder-items-'.$folder->getKey();
    $isClosed = '$store.sidebar.groupIsCollapsed('.\Illuminate\Support\Js::from($folderKey).')';
@endphp

<li
    wire:key="favorite-folder-{{ $folder->getKey() }}"
    x-sort:item="@js($folder->getKey())"
    data-favorite-key="{{ $folder->getKey() }}"
    data-favorite-kind="folder"
    class="fi-sidebar-favorites-folder"
>
    <div
        x-show="$store.sidebar.isOpen"
        x-transition:enter="fi-transition-enter"
        x-transition:enter-start="fi-transition-enter-start"
        x-transition:enter-end="fi-transition-enter-end"
        x-transition:leave="fi-transition-leave"
        x-transition:leave-start="fi-transition-leave-start"
        x-transition:leave-end="fi-transition-leave-end"
        class="fi-sidebar-item group/favorite-folder relative"
    >
        <button
            type="button"
            x-on:click="$store.sidebar.toggleCollapsedGroup(@js($folderKey))"
            x-bind:aria-expanded="! {{ $isClosed }}"
            aria-controls="{{ $itemsId }}"
            class="fi-sidebar-item-btn w-full pe-8 max-sm:pe-13 text-start group-hover/favorite-folder:bg-(--surface-sidebar-hover-bg) [@media(hover:hover)]:group-has-[[aria-haspopup=menu][aria-expanded=true]]/favorite-folder:bg-(--surface-sidebar-hover-bg)"
        >
            {!! svg('lucide-folder-open', 'fi-icon fi-size-lg fi-sidebar-item-icon', ['x-show' => '! '.$isClosed])->toHtml() !!}
            {!! svg('lucide-folder', 'fi-icon fi-size-lg fi-sidebar-item-icon', ['x-show' => $isClosed, 'x-cloak' => ''])->toHtml() !!}
            <span title="{{ $folder->name }}" class="fi-sidebar-item-label truncate">{{ $folder->name }}</span>
        </button>

        <button
            type="button"
            x-on:click="openMenu($el, $event.detail === 0 ? 1 : 0)"
            x-on:keydown.down.prevent="openMenu($el, 1)"
            x-on:keydown.up.prevent="openMenu($el, -1)"
            aria-label="{{ __('favorites.folders.menu') }}"
            title="{{ __('favorites.folders.menu') }}"
            aria-haspopup="menu"
            aria-expanded="false"
            aria-controls="{{ $menuId }}-folder"
            class="absolute inset-y-0 end-1 my-auto flex size-6 items-center justify-center rounded-md text-gray-500 opacity-0 max-sm:size-11 transition hover:bg-gray-200/70 hover:text-gray-700 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 aria-expanded:opacity-100 group-hover/favorite-folder:opacity-100 pointer-coarse:opacity-100 [@media(hover:hover)]:aria-expanded:bg-gray-200/70 [@media(hover:hover)]:aria-expanded:text-gray-700 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200 dark:[@media(hover:hover)]:aria-expanded:bg-white/10 dark:[@media(hover:hover)]:aria-expanded:text-gray-200"
        >
            {!! $menuIcons['ellipsis'] !!}
        </button>
    </div>

    <ul
        x-show="! $store.sidebar.isOpen || ! {{ $isClosed }}"
        x-collapse.duration.200ms
        x-sort.ghost="move"
        id="{{ $itemsId }}"
        {{-- A folder may not hold a folder, so this list only accepts favorites. --}}
        x-sort:config="{ group: { name: 'favorites', put: (to, from, item) => item.dataset.favoriteKind === 'record' }, delay: 200, delayOnTouchOnly: true, animation: $dragAnimation() }"
        data-favorite-folder="{{ $folder->getKey() }}"
        class="fi-sidebar-favorites-folder-items"
    >
        @forelse ($folder->children as $favorite)
            @include('livewire.app.favorites-sidebar-nav.favorite', ['favorite' => $favorite])
        @empty
            <li
                x-sort:ignore
                x-show="$store.sidebar.isOpen"
                x-transition:enter="fi-transition-enter"
                x-transition:enter-start="fi-transition-enter-start"
                x-transition:enter-end="fi-transition-enter-end"
                x-transition:leave="fi-transition-leave"
                x-transition:leave-start="fi-transition-leave-start"
                x-transition:leave-end="fi-transition-leave-end"
                data-favorite-folder-empty
                role="status"
                class="py-2 ps-7 pe-3 text-xs text-gray-500 dark:text-gray-400"
            >
                {{ __('favorites.folders.empty') }}
            </li>
        @endforelse
    </ul>
</li>
