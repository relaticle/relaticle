@use('Relaticle\Sequences\Data\Trigger')
@props(['state'])

<x-filament::badge size="sm" :color="match ($state) { 'fallback', 'blocked' => 'warning', Trigger::REVIEW, Trigger::AUTOMATIC => 'success', default => 'gray' }">
    {{ __($state === Trigger::REVIEW ? 'sequences::trigger.review' : 'sequences::trigger.state_'.$state) }}
</x-filament::badge>
