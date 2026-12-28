@php($manager = $this->getCachedRelationManagers()[$this->activeRelationManager ?? ''] ?? null)

<div data-record-dialogs>
    <x-filament-actions::modals />

    <div class="hidden in-[[role=tabpanel]:not([aria-busy=true])]:block">
        @if ($manager)
            @livewire($manager, ['ownerRecord' => $this->getRecord(), 'pageClass' => $this::class, ...$manager::getDefaultProperties()], key($manager))
        @endif
    </div>
</div>
