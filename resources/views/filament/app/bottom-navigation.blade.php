@php
    $currentUrl = \Livewire\Livewire::originalUrl();
    $currentTab = \App\Enums\PhoneTab::forUrl($currentUrl);
@endphp

<nav
    aria-label="{{ __('filament/panel.bottom_navigation.label') }}"
    x-data="{ tapped: null }"
    class="fi-bottom-nav"
>
    @foreach (\App\Enums\PhoneTab::cases() as $tab)
        @php($isRoot = $tab === $currentTab && $tab->isRoot($currentUrl))

        <a
            @if ($isRoot)
                href="{{ $tab->url() }}"
                x-on:click.prevent="window.scrollTo({ top: 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })"
            @else
                {{ \Filament\Support\generate_href_html($tab->url()) }}
                x-on:click="tapped = @js($tab->value)"
            @endif
            @if ($tab === $currentTab) aria-current="page" @endif
            data-tab="{{ $tab->value }}"
            x-bind:class="{ 'fi-active': (tapped ?? @js($currentTab->value)) === @js($tab->value) }"
            @class(['fi-bottom-nav-item', 'fi-active' => $tab === $currentTab])
        >
            <span class="relative">
                <x-filament::icon :icon="$tab->icon()" />

                @if ($tab === \App\Enums\PhoneTab::Home && $currentTab !== $tab)
                    <span x-cloak x-show="$store.inbox > 0" class="fi-bottom-nav-dot">
                        <span class="sr-only">{{ __('filament/panel.phone.unread') }}</span>
                    </span>
                @endif
            </span>
            <span class="fi-bottom-nav-label">{{ $tab->label() }}</span>
        </a>
    @endforeach
</nav>
