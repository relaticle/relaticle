@php
    $items = array_filter(
        \Relaticle\EmailIntegration\Filament\Pages\EmailInboxPage::sectionNavigationItems(),
        fn (\Filament\Navigation\NavigationItem $item): bool => $item->isVisible(),
    );
    $current = $items[$this->sectionKey()] ?? null;
@endphp

<div class="shrink-0 lg:hidden" data-section-menu>
    <x-filament::dropdown placement="bottom-start" size="sm">
        <x-slot name="trigger">
            <button
                type="button"
                class="flex h-9 items-center gap-1 rounded-lg px-2 text-base font-semibold text-gray-950 hover:bg-gray-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:text-white dark:hover:bg-white/5"
                aria-label="{{ __('filament/pages/email-inbox.views.menu') }}"
            >
                {{ $current?->getLabel() ?? __('filament/pages/email-inbox.navigation_label') }}
                <x-filament::icon icon="lucide-chevron-down" class="size-4 text-gray-400" />
            </button>
        </x-slot>

        <x-filament::dropdown.list>
            @foreach ($items as $item)
                <x-filament::dropdown.list.item
                    tag="a"
                    :href="$item->getUrl()"
                    wire:navigate
                    :badge="$item->getBadge()"
                    badge-color="gray"
                >
                    <span class="flex min-w-0 items-center gap-2">
                        <span class="min-w-0 truncate">{{ $item->getLabel() }}</span>
                        @if ($item === $current)
                            <x-filament::icon icon="lucide-check" class="fi-menu-check" />
                        @endif
                    </span>
                </x-filament::dropdown.list.item>
            @endforeach
        </x-filament::dropdown.list>
    </x-filament::dropdown>
</div>
