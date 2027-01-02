@use('Relaticle\Sequences\Data\Step')

@php($steps = $sequence->draft->steps)

<div data-sequence-card wire:key="card-{{ $sequence->id }}"
    class="sequence-card group relative flex min-w-0 flex-col text-sm hover:shadow-sm hover:ring-gray-300 dark:hover:ring-white/25">
    <div class="flex h-10 items-center justify-between gap-2 px-4 pt-2">
        @include('sequences::components.status')
        {{-- Over the card's link. An open menu also outranks the tools of the cards after it. --}}
        <div class="relative z-1 -me-1.5 flex items-center pointer-coarse:gap-2 has-[[aria-expanded=true]]:z-40">
            @include('sequences::components.library-star')
            @include('sequences::components.library-menu')
        </div>
    </div>
    <div class="px-4 pt-1">
        @include('sequences::components.library-link')
        @if ($sequence->description)
            <p data-sequence-description class="sequence-hint mt-1 line-clamp-2 wrap-anywhere">{{ $sequence->description }}</p>
        @endif
    </div>
    <div class="mt-auto flex min-h-12 items-center gap-2 px-4 pt-3 pb-3">
        @include('sequences::components.step-icons', ['kinds' => array_column($steps, 'kind'), 'names' => array_map(static fn (Step $step): string => $step->label(), $steps)])
        <span class="sequence-hint">{{ trans_choice('sequences::sequences.step_count', count($steps)) }}</span>
    </div>
    <div class="border-t border-gray-100 px-4 py-2 dark:border-white/10">@include('sequences::components.library-runs')</div>
</div>
