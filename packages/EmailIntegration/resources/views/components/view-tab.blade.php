@props(['view', 'active', 'badge' => null])

<button
    type="button"
    wire:click="setView('{{ $view->value }}')"
    wire:loading.attr="disabled"
    data-view="{{ $view->value }}"
    @if ($active) aria-current="true" @endif
    @class([
        'flex shrink-0 items-center gap-2 rounded-lg px-3 py-1.5 text-sm font-medium whitespace-nowrap transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500',
        'bg-gray-100 text-gray-900 dark:bg-white/10 dark:text-white' => $active,
        'text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-gray-200' => ! $active,
    ])
>
    <x-filament::loading-indicator class="size-4 shrink-0" wire:loading wire:target="setView('{{ $view->value }}')" />
    {{ $view->getLabel() }}
    @if ($badge > 0)
        <span @class([
            'rounded-md px-1.5 text-xs font-medium tabular-nums',
            'bg-white text-gray-700 ring-1 ring-gray-200 dark:bg-white/10 dark:text-gray-200 dark:ring-0' => $active,
            'bg-gray-100 text-gray-600 dark:bg-white/5 dark:text-gray-400' => ! $active,
        ])>{{ \Relaticle\EmailIntegration\Enums\ConversationView::countLabel($badge) }}</span>
    @endif
</button>
