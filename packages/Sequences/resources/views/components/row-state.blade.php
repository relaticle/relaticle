@use('Relaticle\Sequences\Models\Enrollment')

@php($look = Enrollment::stateLook($state))
<x-filament::badge size="sm" :color="$look['color']" :icon="$look['icon']" class="shrink-0"><span data-row-state>{{ Enrollment::stateLabel($state) }}</span></x-filament::badge>
