@use('Relaticle\Sequences\Models\Enrollment')

@php($look = Enrollment::stateLook($state))
<span @class([
    'flex shrink-0 items-center gap-1 font-medium',
    match ($look['color']) {
        'warning' => 'text-warning-700 dark:text-warning-400',
        'danger' => 'text-danger-700 dark:text-danger-400',
        'success' => 'text-success-700 dark:text-success-400',
        'primary' => 'text-primary-700 dark:text-primary-400',
        default => 'text-gray-600 dark:text-gray-300',
    },
])>
    <x-filament::icon :icon="$look['icon']" class="size-3.5 shrink-0" />
    <span data-row-state>{{ $label ?? Enrollment::stateLabel($state) }}</span>
</span>
