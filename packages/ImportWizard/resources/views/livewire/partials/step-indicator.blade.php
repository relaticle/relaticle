<nav class="fi-import-steps mb-8" aria-label="{{ __('Progress') }}">
    <ol role="list" class="flex flex-wrap items-center gap-x-4 gap-y-2 sm:gap-x-2">
        @foreach ([1 => __('Upload'), 2 => __('Map'), 3 => __('Review'), 4 => __('Import')] as $step => $label)
            @php
                $isCompleted = $step < $currentStep;
                $isCurrent = $step === $currentStep;
            @endphp
            <li
                @if ($isCurrent) aria-current="step" @endif
                @class(['flex items-center', 'fi-import-step-reached' => $isCurrent || $isCompleted])
            >
                @if ($isCompleted && ! $importStarted)
                    <button
                        type="button"
                        wire:click="goToStep({{ $step }})"
                        class="flex items-center gap-2 text-sm transition-colors cursor-pointer hover:opacity-80"
                    >
                        <span class="inline-flex items-center justify-center h-5 w-5 rounded text-xs font-medium bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-300">{{ $step }}</span>
                        <span class="text-gray-500 dark:text-gray-400">{{ $label }}</span>
                    </button>
                @else
                    <span class="flex items-center gap-2 text-sm">
                        <span @class([
                            'inline-flex items-center justify-center h-5 w-5 rounded text-xs font-medium',
                            'bg-primary-600 text-white' => $isCurrent,
                            'bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-300' => !$isCurrent,
                        ])>{{ $step }}</span>
                        <span @class([
                            'text-gray-950 dark:text-white' => $isCurrent,
                            'text-gray-500 dark:text-gray-400' => !$isCurrent,
                        ])>{{ $label }}</span>
                    </span>
                @endif
                @if ($step < 4)
                    <x-filament::icon icon="lucide-chevron-right" class="hidden sm:block h-4 w-4 text-gray-300 dark:text-gray-600 mx-2" />
                @endif
            </li>
        @endforeach
    </ol>
</nav>
