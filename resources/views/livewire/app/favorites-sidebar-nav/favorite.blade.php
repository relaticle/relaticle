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
        class="fi-sidebar-item-btn pe-8 max-sm:pe-13 group-hover/favorite-item:bg-(--surface-sidebar-hover-bg) [@media(hover:hover)]:group-has-aria-expanded/favorite-item:bg-(--surface-sidebar-hover-bg)"
    >
        @if (filled($logo))
            <span x-data="{ broken: false }" class="contents">
                <img
                    src="{{ $logo }}"
                    alt=""
                    x-show="! broken"
                    x-on:error="broken = true"
                    class="fi-sidebar-item-icon max-w-none shrink-0 rounded-[3px] object-cover ring-1 ring-gray-950/5 dark:ring-white/10"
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

        <x-filament::dropdown.list>
            <x-filament::dropdown.list.item
                icon="lucide-arrow-up"
                :disabled="$previous === null"
                wire:click="move({{ $key }}, {{ $parent }}, null, {{ \Illuminate\Support\Js::from($previous) }})"
            >
                {{ __('favorites.actions.move_up') }}
            </x-filament::dropdown.list.item>
            <x-filament::dropdown.list.item
                icon="lucide-arrow-down"
                :disabled="$next === null"
                wire:click="move({{ $key }}, {{ $parent }}, {{ \Illuminate\Support\Js::from($next) }}, null)"
            >
                {{ __('favorites.actions.move_down') }}
            </x-filament::dropdown.list.item>
            @if ($folders->isNotEmpty())
                <x-filament::dropdown placement="right-start" width="fi-sidebar-favorite-folder-picker" teleport>
                    <x-slot name="trigger">
                        <x-filament::dropdown.list.item icon="lucide-folder-input">
                            {{ __('favorites.actions.move') }}
                        </x-filament::dropdown.list.item>
                    </x-slot>

                    @foreach ([collect([null]), $folders] as $choices)
                        <x-filament::dropdown.list>
                            @foreach ($choices as $destination)
                                @php
                                    $choiceLabel = $destination?->name ?? __('favorites.actions.no_folder');
                                @endphp
                                <x-filament::dropdown.list.item
                                    :icon="$destination ? 'lucide-folder' : 'lucide-folder-output'"
                                    wire:click="move({{ $key }}, {{ \Illuminate\Support\Js::from($destination?->getKey()) }}, null, null)"
                                >
                                    @if ($favorite->parent_id === $destination?->getKey())
                                        <span class="flex w-full items-center gap-2"><span class="truncate">{{ $choiceLabel }}</span>{{ svg('lucide-check', 'fi-menu-check') }}</span>
                                    @else
                                        {{ $choiceLabel }}
                                    @endif
                                </x-filament::dropdown.list.item>
                            @endforeach
                        </x-filament::dropdown.list>
                    @endforeach
                </x-filament::dropdown>
            @endif
        </x-filament::dropdown.list>

        <x-filament::dropdown.list>
            <x-filament::dropdown.list.item icon="lucide-star-off" wire:click="removeFavorite({{ $key }})">
                {{ __('favorites.actions.remove') }}
            </x-filament::dropdown.list.item>
        </x-filament::dropdown.list>
    </x-filament::dropdown>
</li>
