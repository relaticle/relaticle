@php
    $entity = \App\Enums\CrmEntity::tryFromModel($favorite->record);
    $name = $favorite->record->{$entity->titleColumn()};
    $url = app(\App\Support\CanonicalRecordUrl::class)->build($entity, $favorite->record_id, $workspace);
    $isActive = $url !== null && $currentUrl === $url;
    $logo = $favorite->record instanceof \Filament\Models\Contracts\HasAvatar ? $favorite->record->getFilamentAvatarUrl() : null;
    $accessibleName = $name.', '.$entity->label();
    $key = \Illuminate\Support\Js::from($favorite->getKey());
    $parent = \Illuminate\Support\Js::from($favorite->parent_id);
    $previous = $siblings->get($index - 1)?->getKey();
    $next = $siblings->get($index + 1)?->getKey();
    $previousJs = \Illuminate\Support\Js::from($previous);
    $nextJs = \Illuminate\Support\Js::from($next);
    $none = \Illuminate\Support\Js::from(null);
    // Plain items, not Blade components: a component per item rendered 90 favorites in 280 ms.
    $menuIcons = once(fn (): array => collect(['arrow-up', 'arrow-down', 'folder-input', 'folder', 'folder-output', 'star-off'])
        ->mapWithKeys(fn (string $icon): array => [$icon => svg("lucide-{$icon}", 'fi-icon fi-size-md')->toHtml()])
        ->put('check', svg('lucide-check', 'fi-menu-check')->toHtml())
        ->all());
    $icon = \Filament\Support\generate_icon_html($entity->icon(), attributes: new \Filament\Support\View\ComponentAttributeBag(['class' => 'fi-sidebar-item-icon']), size: \Filament\Support\Enums\IconSize::Large);
@endphp

<li
    wire:key="favorite-record-{{ $favorite->getKey() }}"
    x-sort:item="@js($favorite->getKey())"
    data-favorite-key="{{ $favorite->getKey() }}"
    data-favorite-kind="record"
    @class([
        'fi-sidebar-item group/favorite-item relative',
        'fi-active' => $isActive,
    ])
>
    <a
        @if ($url !== null) href="{{ $url }}" @endif
        @if ($isActive) aria-current="page" @endif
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
        @if ($favorite->parent_id !== null) x-bind:class="{ 'ps-7': $store.sidebar.isOpen }" @endif
        class="fi-sidebar-item-btn pe-8 max-sm:pe-13 group-hover/favorite-item:bg-(--surface-sidebar-hover-bg) [@media(hover:hover)]:group-has-[[aria-haspopup=menu][aria-expanded=true]]/favorite-item:bg-(--surface-sidebar-hover-bg)"
    >
        @if (filled($logo))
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
            x-show="$store.sidebar.isOpen"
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

    <x-filament::dropdown x-show="$store.sidebar.isOpen" placement="bottom-end" width="fi-sidebar-favorite-menu" teleport class="absolute inset-y-0 end-1 my-auto flex h-6 items-center max-sm:h-11">
        <x-slot name="trigger">
            <button
                type="button"
                aria-label="{{ __('favorites.actions.menu', ['name' => $name]) }}"
                title="{{ __('favorites.actions.menu', ['name' => $name]) }}"
                x-bind:class="{ 'opacity-100': isOpen }"
                class="flex size-6 items-center justify-center rounded-md text-gray-500 opacity-0 max-sm:size-11 transition hover:bg-gray-200/70 hover:text-gray-700 focus-visible:opacity-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 group-hover/favorite-item:opacity-100 pointer-coarse:opacity-100 [@media(hover:hover)]:aria-expanded:bg-gray-200/70 [@media(hover:hover)]:aria-expanded:text-gray-700 dark:text-gray-400 dark:hover:bg-white/10 dark:hover:text-gray-200 dark:[@media(hover:hover)]:aria-expanded:bg-white/10 dark:[@media(hover:hover)]:aria-expanded:text-gray-200"
            >
                <x-lucide-ellipsis class="size-4" />
            </button>
        </x-slot>

        <div class="fi-dropdown-list" role="group">
            @foreach ([[$previous, 'arrow-up', 'move_up', $none, $previousJs], [$next, 'arrow-down', 'move_down', $nextJs, $none]] as [$neighbour, $menuIcon, $menuLabel, $after, $before])
                <button
                    type="button"
                    role="menuitem"
                    tabindex="-1"
                    @if ($neighbour === null) aria-disabled="true" @else wire:click="move({{ $key }}, {{ $parent }}, {{ $after }}, {{ $before }})" @endif
                    @class(['fi-dropdown-list-item', 'fi-disabled' => $neighbour === null])
                >
                    {!! $menuIcons[$menuIcon] !!}
                    <span class="fi-dropdown-list-item-label">{{ __("favorites.actions.{$menuLabel}") }}</span>
                </button>
            @endforeach
            @if ($folders->isNotEmpty())
                <x-filament::dropdown placement="right-start" width="fi-sidebar-favorite-folder-picker" teleport>
                    <x-slot name="trigger">
                        <button type="button" role="menuitem" tabindex="-1" class="fi-dropdown-list-item">
                            {!! $menuIcons['folder-input'] !!}
                            <span class="fi-dropdown-list-item-label">{{ __('favorites.actions.move') }}</span>
                        </button>
                    </x-slot>

                    @foreach ([[null], $folders] as $choices)
                        <div class="fi-dropdown-list" role="group">
                            @foreach ($choices as $destination)
                                <button
                                    type="button"
                                    role="menuitem"
                                    tabindex="-1"
                                    wire:click="move({{ $key }}, {{ \Illuminate\Support\Js::from($destination?->getKey()) }}, null, null)"
                                    class="fi-dropdown-list-item"
                                >
                                    {!! $menuIcons[$destination ? 'folder' : 'folder-output'] !!}
                                    <span class="fi-dropdown-list-item-label">
                                        <span class="flex w-full items-center gap-2">
                                            <span class="truncate">{{ $destination?->name ?? __('favorites.actions.no_folder') }}</span>
                                            @if ($favorite->parent_id === $destination?->getKey())
                                                {!! $menuIcons['check'] !!}
                                            @endif
                                        </span>
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    @endforeach
                </x-filament::dropdown>
            @endif
        </div>

        <div class="fi-dropdown-list" role="group">
            <button type="button" role="menuitem" tabindex="-1" wire:click="removeFavorite({{ $key }})" class="fi-dropdown-list-item">
                {!! $menuIcons['star-off'] !!}
                <span class="fi-dropdown-list-item-label">{{ __('favorites.actions.remove') }}</span>
            </button>
        </div>
    </x-filament::dropdown>
</li>
