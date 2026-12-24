@php
    $creatable = collect([
        \App\Filament\Resources\PeopleResource::class,
        \App\Filament\Resources\CompanyResource::class,
        \App\Filament\Resources\OpportunityResource::class,
        \App\Filament\Resources\TaskResource::class,
        \App\Filament\Resources\NoteResource::class,
    ])->filter(fn (string $resource): bool => $resource::canCreate());
@endphp

@if ($creatable->isNotEmpty())
    <x-filament::dropdown placement="bottom-end" teleport class="fi-phone-create sm:hidden">
        <x-slot name="trigger">
            <button type="button" aria-label="{{ __('filament/panel.phone.create') }}" class="fi-phone-bar-btn">
                <x-filament::icon icon="lucide-plus" />
            </button>
        </x-slot>

        <x-filament::dropdown.list>
            @foreach ($creatable as $resource)
                <x-filament::dropdown.list.item
                    :href="$resource::getUrl('index', ['action' => 'create'])"
                    :icon="$resource::getNavigationIcon()"
                    tag="a"
                >
                    {{ \Illuminate\Support\Str::ucfirst($resource::getModelLabel()) }}
                </x-filament::dropdown.list.item>
            @endforeach
        </x-filament::dropdown.list>
    </x-filament::dropdown>
@endif
