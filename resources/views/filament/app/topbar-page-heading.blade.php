{{-- The app panel's page title, shown in the topbar rather than in the page body.

     Expects: $heading, and optionally $headingStart. A page outside a resource
     shows an icon by defining getHeadingIcon().

     The teleport target lives inside the Topbar Livewire component, which is not
     re-rendered by a page navigation and whose own morph removes any child it did
     not itself render. Two things go wrong on their own:

       - a morph of the topbar (tenant switch, topbar action, a $refresh aimed at
         it) deletes this node, and since the inline h1 is suppressed for this
         panel the page is left with no heading at all;
       - a wire:navigate to a page that renders no heading leaves the previous
         page's node sitting in the topbar, so the dashboard wears the title of
         wherever you came from.

     The first is a real defect. The second is what the obvious fix for it
     causes: hold a reference to the node and re-append it, and you defeat the
     cleanup Alpine already does when the source page is destroyed. So the sync
     in the panel layout reads THIS template every time rather than remembering
     anything, and the rule it enforces is simply that the topbar shows the
     heading the current page rendered and nothing otherwise. --}}
@php
    $headingIcon = match (true) {
        filled($headingStart ?? null) => null,
        $this instanceof \Filament\Resources\Pages\Page => $this::getResource()::getNavigationIcon(),
        method_exists($this, 'getHeadingIcon') => $this->getHeadingIcon(),
        default => null,
    };

    [$backUrl, $backLabel] = match (true) {
        filled($headingStart ?? null), $this instanceof \App\Filament\Pages\Records => [null, null],
        $this instanceof \App\Filament\Pages\AllSettings => [\App\Filament\Pages\Dashboard::getUrl(), __('filament/panel.settings_layout.back_to_app')],
        \App\Filament\Pages\AllSettings::isParentOf($this) => [\App\Filament\Pages\AllSettings::getUrl(), __('filament/panel.phone.back_to_settings')],
        \App\Enums\PhoneTab::forUrl(\Livewire\Livewire::originalUrl()) === \App\Enums\PhoneTab::Records => [\App\Filament\Pages\Records::getUrl(), __('filament/panel.phone.back')],
        default => [null, null],
    };
    $headingEnd = method_exists($this, 'getHeadingEnd') ? $this->getHeadingEnd() : null;
    $viewName = method_exists($this, 'getActiveViewName') ? $this->getActiveViewName() : null;
    $selectionLabel = match (true) {
        method_exists($this, 'getSelectionLabel') => $this->getSelectionLabel(),
        method_exists($this, 'getFilterBarData') && method_exists($this, 'getTable') => __('filament/panel.phone.select', ['records' => \Illuminate\Support\Str::lower(strip_tags((string) $heading))]),
        default => null,
    };
@endphp

<template x-teleport=".fi-topbar-start" data-page-heading-source>
    <div
        data-page-heading
        class="fi-topbar-page-heading"
        title="{{ str(strip_tags((string) $heading))->squish() }}"
    >
        @if ($backUrl !== null)
            <a
                {{ \Filament\Support\generate_href_html($backUrl) }}
                aria-label="{{ $backLabel }}"
                class="fi-phone-back sm:hidden"
            >
                <x-filament::icon icon="lucide-chevron-left" />
            </a>
        @endif

        @if (filled($headingIcon))
            <x-filament::icon :icon="$headingIcon" class="fi-topbar-page-icon" />
        @endif

        @if (filled($headingStart ?? null))
            {{ $headingStart }}
        @endif

        @if (filled($viewName))
            <div class="fi-phone-views">
                <h1 class="fi-topbar-page-title">{{ $heading }}</h1>
                <button
                    type="button"
                    x-data
                    x-on:click="openPhoneSheet('.fi-view-switcher', $el)"
                    aria-haspopup="menu"
                    aria-label="{{ __('filament/panel.tables.views.switch', ['name' => $viewName]) }}"
                    class="fi-phone-views-btn sm:hidden"
                >
                    <span class="truncate">{{ $viewName }}</span>
                    <x-filament::icon icon="lucide-chevron-down" />
                </button>
            </div>
        @else
            <h1 class="fi-topbar-page-title">{{ $heading }}</h1>
        @endif

        @if (filled($headingEnd))
            <div class="fi-phone-heading-end sm:hidden">{{ $headingEnd }}</div>
        @endif

        @if (filled($selectionLabel))
            <div x-data class="fi-phone-selecting">
                <button type="button" x-on:click="phoneSelection.stop()" class="fi-phone-text-btn">{{ __('filament/panel.phone.cancel') }}</button>
                <span aria-live="polite">{{ $selectionLabel }}</span>
                <button type="button" x-on:click="phoneSelection.selectPage()" class="fi-phone-text-btn">{{ __('filament/panel.phone.select_page') }}</button>
            </div>
        @endif
    </div>
</template>
