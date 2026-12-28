@php($manager = $this->getCachedRelationManagers()[$this->activeRelationManager ?? ''] ?? null)

<div data-record-dialogs>
    <x-filament-actions::modals />

    <template x-data x-teleport="#company-tab">
        <div>
            @if ($manager)
                @livewire($manager, ['ownerRecord' => $this->getRecord(), 'pageClass' => $this::class, ...$manager::getDefaultProperties()], key($manager))
            @endif
        </div>
    </template>
</div>
