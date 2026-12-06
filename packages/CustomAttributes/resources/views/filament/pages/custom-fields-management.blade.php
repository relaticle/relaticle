<x-filament-panels::page>
    {{-- Record types in a menu above the fields on phones, as tabs beside them from md --}}
    <div class="flex flex-col gap-6 md:flex-row">
        <x-filament::dropdown placement="bottom-start" width="xs" class="fi-page-sub-navigation-dropdown">
            <x-slot name="trigger">
                <x-filament::button
                    color="gray"
                    :icon="\Filament\Support\Icons\Heroicon::ChevronDown"
                    :icon-alias="\Filament\View\PanelsIconAlias::SUB_NAVIGATION_MOBILE_MENU_BUTTON"
                    icon-position="after"
                >
                    {{ $this->entityTypes[$this->currentEntityType] ?? '' }}
                </x-filament::button>
            </x-slot>

            <x-filament::dropdown.list>
                @foreach ($this->entityTypes as $key => $label)
                    @php
                        $isCurrent = $key === $this->currentEntityType;
                    @endphp
                    <x-filament::dropdown.list.item
                        color="gray"
                        :icon="\Relaticle\CustomAttributes\Facades\Entities::getEntity($key)?->getIcon() ?? 'heroicon-o-document'"
                        :aria-current="$isCurrent ? 'true' : null"
                        wire:click="setCurrentEntityType('{{ addslashes($key) }}')"
                        x-on:click="close()"
                    >
                        {{ $label }}

                        @if ($isCurrent)
                            <x-slot name="badge">
                                <x-filament::icon icon="lucide-check" class="fi-menu-check" />
                            </x-slot>
                        @endif
                    </x-filament::dropdown.list.item>
                @endforeach
            </x-filament::dropdown.list>
        </x-filament::dropdown>

        <div class="hidden shrink-0 min-w-48 md:block [&_.fi-badge]:ml-auto">
            <x-filament::tabs :label="__('custom-fields::custom-fields.common.record_types')" :vertical="true">
                @foreach ($this->entityTypes as $key => $label)
                    @php
                        $entity = \Relaticle\CustomAttributes\Facades\Entities::getEntity($key);
                        $fieldCount = $this->entityFieldCounts[$key] ?? 0;
                    @endphp
                    <x-filament::tabs.item
                        :icon="$entity?->getIcon() ?? 'heroicon-o-document'"
                        :active="$key === $this->currentEntityType"
                        :badge="$this->searchingFields ? null : $fieldCount"
                        wire:click="setCurrentEntityType('{{ addslashes($key) }}')"
                    >
                        {{ $label }}
                    </x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>
        </div>

        <div class="flex-1 min-w-0">
            @livewire('manage-fields-table', [
                'entityType' => $this->currentEntityType,
            ], key('manage-fields-table-' . $this->currentEntityType))
        </div>
    </div>
</x-filament-panels::page>
