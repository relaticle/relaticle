@use('Illuminate\Support\Facades\Date')

@php
    $notes = ($notes ?? true) ? $step->notes : '';
    $frozen = $progress['prepared'][$step->id] ?? null;
    $shown = $frozen ?? $progress['previews'][$step->id] ?? null;
    $writes = $step->id === ($progress['change']['stepId'] ?? null) ? [] : $progress['writes'][$step->id] ?? [];
@endphp

@if ($notes || $writes || $shown)
    <div class="space-y-3 wrap-anywhere">
        @if ($notes)<p class="whitespace-pre-wrap text-gray-600 dark:text-gray-300">{{ $notes }}</p>@endif
        @if ($writes)
            <ul data-step-changes class="text-gray-600 dark:text-gray-300">
                @foreach ($writes as $write)
                    <li class="flex flex-wrap items-baseline gap-x-2">
                        <span>{{ $write['label'] }}</span>
                        <x-filament::icon icon="lucide-arrow-right" class="size-3 shrink-0 self-center text-gray-400" />
                        <span class="font-medium text-gray-950 dark:text-white">{{ $write['text'] ?? __('sequences::record.cleared') }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($shown)
            <div data-step-text="{{ $frozen ? 'frozen' : 'preview' }}">
                <p class="flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400">
                    <x-filament::icon :icon="$frozen ? 'lucide-lock' : 'lucide-eye'" class="size-3.5 shrink-0" />
                    {{ $frozen
                        ? __('sequences::variables.prepared', ['time' => Date::parse($frozen->preparedAt)->setTimezone($zone)->translatedFormat(__('formats.php.date_time'))])
                        : __('sequences::variables.live') }}
                </p>
                @if ($step->subject !== '')
                    <p class="sequence-text mt-2 font-medium"><span class="sr-only">{{ __('sequences::variables.subject') }}:</span> {!! $frozen ? e($frozen->subject) : $shown->subjectPreview !!}</p>
                @endif
                <div class="sequence-text mt-1">{!! $progress['files']->shown($frozen ? $frozen->bodyForMember() : $shown->bodyPreview) !!}</div>
                <x-sequences::files :files="$shown->attachments" :links="$progress['files']" class="mt-2" />
                @if (! $frozen && $shown->pending)
                    <p class="mt-2 flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400"><x-filament::icon icon="lucide-circle-dashed" class="size-3.5 shrink-0" />{{ __('sequences::variables.future') }}</p>
                @endif
                @if (! $frozen && $shown->unwritten)
                    <p data-unwritten class="mt-2 flex items-center gap-1 text-xs text-gray-500 dark:text-gray-400"><x-filament::icon icon="lucide-sparkles" class="size-3.5 shrink-0" />{{ __('sequences::writing.unwritten') }}</p>
                @endif
            </div>
        @endif
    </div>
@endif
