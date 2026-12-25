{{--
    Filament's `filament::components.tenant-menu`, with enter and leave
    transitions on the workspace name. The vendor view toggles it with a bare
    `x-show`, so it popped in and out of the sidebar collapse animation.
--}}
@props([
    'isPhone' => false,
    'teleport' => false,
])

@php
    use Filament\Actions\Action;
    use Illuminate\Support\Arr;

    $currentTenant = filament()->getTenant();
    $currentTenantName = filament()->getTenantName($currentTenant);

    $items = $this->getTenantMenuItems();

    $tenants = $this->getSwitchableTenants();
    $canSwitchTenants = filled($tenants);

    $isSearchable = $canSwitchTenants && (filament()->isTenantMenuSearchable() ?? (count($tenants) >= 10));

    $itemsBeforeAndAfterTenantSwitcher = collect($items)
        ->groupBy(fn (Action $item): bool => $canSwitchTenants && ($item->getSort() < 0), preserveKeys: true)
        ->all();
    $itemsBeforeTenantSwitcher = $itemsBeforeAndAfterTenantSwitcher[true] ?? collect();
    $itemsAfterTenantSwitcher = $itemsBeforeAndAfterTenantSwitcher[false] ?? collect();

    $multiGroupAfterSwitcher = $this->hasMultipleTenantMenuItemGroups();
    $afterSwitcherItemGroups = $multiGroupAfterSwitcher ? $this->getTenantMenuItemGroupsAfterSwitcher() : [];

    $isSidebarCollapsibleOnDesktop = ! $isPhone && filament()->isSidebarCollapsibleOnDesktop();

    if ($isSearchable) {
        foreach ($items as $item) {
            $item->extraAttributes([
                'role' => ($item->getUrl() && (! $item->shouldPostToUrl())) ? 'link' : 'button',
                'tabindex' => '0',
            ], merge: true);
        }
    }
@endphp

@unless ($isPhone)
    {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::TENANT_MENU_BEFORE) }}
@endunless

<x-filament::dropdown
    :menu="! $isSearchable"
    placement="bottom-start"
    size
    :teleport="$teleport"
    :attributes="
        \Filament\Support\prepare_inherited_attributes($attributes)
            ->class(['fi-tenant-menu'])
    "
>
    <x-slot name="trigger">
        <button
            @if ($isSidebarCollapsibleOnDesktop)
                x-data="{ tooltip: false }"
                x-effect="
                    tooltip = $store.sidebar.isOpen
                        ? false
                        : {
                              content: @js(($currentTenantName instanceof \Illuminate\Contracts\Support\Htmlable) ? $currentTenantName->toHtml() : $currentTenantName),
                              allowHTML: @js($currentTenantName instanceof \Illuminate\Contracts\Support\Htmlable),
                              placement: document.dir === 'rtl' ? 'left' : 'right',
                              theme: $store.theme,
                          }
                "
                x-tooltip="tooltip"
            @endif
            type="button"
            class="fi-tenant-menu-trigger"
        >
            <x-filament-panels::avatar.tenant
                :tenant="$currentTenant"
                loading="lazy"
            />

            <span
                @if ($isSidebarCollapsibleOnDesktop)
                    x-show="$store.sidebar.isOpen"
                    x-transition:enter="fi-transition-enter"
                    x-transition:enter-start="fi-transition-enter-start"
                    x-transition:enter-end="fi-transition-enter-end"
                    x-transition:leave="fi-transition-leave"
                    x-transition:leave-start="fi-transition-leave-start"
                    x-transition:leave-end="fi-transition-leave-end"
                @endif
                class="fi-tenant-menu-trigger-text"
            >
                @if ($currentTenant instanceof \Filament\Models\Contracts\HasCurrentTenantLabel)
                    <span class="fi-tenant-menu-trigger-current-tenant-label">
                        {{ $currentTenant->getCurrentTenantLabel() }}
                    </span>
                @endif

                <span class="fi-tenant-menu-trigger-tenant-name">
                    {{ $currentTenantName }}
                </span>
            </span>

            {{
                \Filament\Support\generate_icon_html('lucide-chevron-down', alias: \Filament\View\PanelsIconAlias::TENANT_MENU_TOGGLE_BUTTON, attributes: new \Filament\Support\View\ComponentAttributeBag([
                    'x-show' => $isSidebarCollapsibleOnDesktop ? '$store.sidebar.isOpen' : null,
                    'x-transition:enter' => $isSidebarCollapsibleOnDesktop ? 'fi-transition-enter' : null,
                    'x-transition:enter-start' => $isSidebarCollapsibleOnDesktop ? 'fi-transition-enter-start' : null,
                    'x-transition:enter-end' => $isSidebarCollapsibleOnDesktop ? 'fi-transition-enter-end' : null,
                    'x-transition:leave' => $isSidebarCollapsibleOnDesktop ? 'fi-transition-leave' : null,
                    'x-transition:leave-start' => $isSidebarCollapsibleOnDesktop ? 'fi-transition-leave-start' : null,
                    'x-transition:leave-end' => $isSidebarCollapsibleOnDesktop ? 'fi-transition-leave-end' : null,
                ]))
            }}
        </button>
    </x-slot>

    @if ($itemsBeforeTenantSwitcher->isNotEmpty())
        <x-filament::dropdown.list>
            @foreach ($itemsBeforeTenantSwitcher as $item)
                {{ $item }}
            @endforeach
        </x-filament::dropdown.list>
    @endif

    @if ($canSwitchTenants)
        <div x-data="filamentTenantMenu">
            <x-filament::dropdown.list>
                @if ($isSearchable)
                    <div x-id="['input']">
                        <label x-bind:for="$id('input')" class="fi-sr-only">
                            {{ __('filament-panels::layout.tenant_menu.search_field.label') }}
                        </label>

                        <x-filament::input
                            x-bind:id="$id('input')"
                            x-model="search"
                            :placeholder="__('filament-panels::layout.tenant_menu.search_field.placeholder')"
                            type="search"
                        />
                    </div>
                @endif

                @foreach ($tenants as $tenant)
                    @php
                        $tenantImage = filament()->getTenantAvatarUrl($tenant);
                        $tenantName = filament()->getTenantName($tenant);
                        $tenantUrl = filament()->getUrl($tenant);
                    @endphp

                    <div
                        class="fi-tenant-menu-item"
                        x-show="matchesSearch(@js(($tenantName instanceof \Illuminate\Contracts\Support\Htmlable) ? html_entity_decode(strip_tags($tenantName->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $tenantName))"
                    >
                        @if ($isSearchable)
                            <a
                                {{ \Filament\Support\generate_href_html($tenantUrl) }}
                                class="fi-dropdown-list-item"
                            >
                                @if ($tenantImage)
                                    <div
                                        class="fi-dropdown-list-item-image"
                                        style="
                                            background-image: url('{{ $tenantImage }}');
                                        "
                                    ></div>
                                @endif

                                <span class="fi-dropdown-list-item-label">
                                    {{ $tenantName }}
                                </span>
                            </a>
                        @else
                            <x-filament::dropdown.list.item
                                :href="$tenantUrl"
                                :image="$tenantImage"
                                tag="a"
                            >
                                {{ $tenantName }}
                            </x-filament::dropdown.list.item>
                        @endif
                    </div>
                @endforeach
            </x-filament::dropdown.list>
        </div>
    @endif

    @if ($multiGroupAfterSwitcher && $afterSwitcherItemGroups !== [])
        @foreach ($afterSwitcherItemGroups as $afterSwitcherGroup)
            <x-filament::dropdown.list>
                @foreach ($afterSwitcherGroup as $item)
                    {{ $item }}
                @endforeach
            </x-filament::dropdown.list>
        @endforeach
    @elseif ($itemsAfterTenantSwitcher->isNotEmpty())
        <x-filament::dropdown.list>
            @foreach ($itemsAfterTenantSwitcher as $item)
                {{ $item }}
            @endforeach
        </x-filament::dropdown.list>
    @endif

    @if ($isPhone && auth()->user()?->can('manageMembers', $currentTenant))
        <x-filament::dropdown.list>
            <x-filament::dropdown.list.item icon="lucide-user-plus" x-on:click="$dispatch('open-invite-workspace-members'); close()">
                {{ __('filament/pages/dashboard.activation.invite_members') }}
            </x-filament::dropdown.list.item>
        </x-filament::dropdown.list>
    @endif
</x-filament::dropdown>

@unless ($isPhone)
    {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::TENANT_MENU_AFTER) }}
@endunless
