@use('Relaticle\Sequences\Data\Step')

@if ($kinds)
    <span class="flex items-center">
        @foreach (array_slice($kinds, 0, 4) as $index => $kind)
            @unless ($loop->first)<span class="h-px w-2 bg-gray-300 dark:bg-white/20"></span>@endunless
            <span class="sequence-marker" data-preview-kind="{{ $kind }}" aria-label="{{ $names[$index] }}" role="img">
                <x-filament::icon :icon="Step::ICONS[$kind]" class="size-3.5" />
            </span>
        @endforeach
    </span>
@endif
