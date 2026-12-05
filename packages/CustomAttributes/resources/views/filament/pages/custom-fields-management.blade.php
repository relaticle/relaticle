<x-filament-panels::page>
    {{-- Entity tabs above the fields on phones, beside them from md --}}
    <div class="flex flex-col gap-6 md:flex-row">
        @foreach ([false, true] as $isVertical)
            <div @class([
                'min-w-0 md:hidden' => ! $isVertical,
                'hidden shrink-0 min-w-48 md:block [&_.fi-badge]:ml-auto' => $isVertical,
            ])>
                <x-filament::tabs label="Entity tabs" :vertical="$isVertical">
                    @foreach ($this->entityTypes as $key => $label)
                        @php
                            $entity = \Relaticle\CustomAttributes\Facades\Entities::getEntity($key);
                            $fieldCount = $this->entityFieldCounts[$key] ?? 0;
                        @endphp
                        <x-filament::tabs.item
                            :icon="$entity?->getIcon() ?? 'heroicon-o-document'"
                            :active="$key === $this->currentEntityType"
                            :badge="$fieldCount"
                            wire:click="setCurrentEntityType('{{ addslashes($key) }}')"
                        >
                            {{ $label }}
                        </x-filament::tabs.item>
                    @endforeach
                </x-filament::tabs>
            </div>
        @endforeach

        <div class="flex-1 min-w-0">
            @livewire('manage-fields-table', [
                'entityType' => $this->currentEntityType,
            ], key('manage-fields-table-' . $this->currentEntityType))
        </div>
    </div>
</x-filament-panels::page>
