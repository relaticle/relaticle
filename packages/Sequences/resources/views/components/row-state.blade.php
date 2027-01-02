@use('Relaticle\Sequences\Models\Enrollment')

@php($look = Enrollment::stateLook($state))
<x-filament::badge size="sm" :color="$look['color']" :icon="$look['icon']" class="max-w-full">
    <span data-row-state class="whitespace-normal wrap-anywhere">{{ Enrollment::stateLabel($state) }}</span>
</x-filament::badge>
