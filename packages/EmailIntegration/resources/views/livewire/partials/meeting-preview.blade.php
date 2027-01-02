<div class="flex flex-col gap-5 p-4">
    <div class="min-w-0">
        <p class="text-base font-semibold break-words text-gray-950 dark:text-white">{{ $meeting->title }}</p>
        <time class="mt-1 block text-sm text-gray-600 dark:text-gray-300" datetime="{{ $time['datetime'] }}">
            {{ $time['start_date'] }}{{ $time['start_time'] === null ? '' : ", {$time['start_time']}" }}
            @if ($time['end_date'] !== null || $time['end_time'] !== null)
                → {{ implode(', ', array_filter([$time['end_date'], $time['end_time']])) }}
            @endif
            @if ($time['all_day'])
                ({{ __('filament/resources/meeting.time.all_day') }})
            @endif
        </time>
        @if ($time['relative'] !== null)
            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ $time['relative'] }}</p>
        @endif
        <div class="mt-2 flex">
            @include('email-integration::filament.infolists.partials.rsvp-pill', ['status' => $reply])
        </div>
    </div>

    @if ($guests->isNotEmpty())
        <section>
            <h3 class="text-xs text-gray-500 dark:text-gray-400">{{ __('filament/resources/meeting.sections.participants.heading') }}</h3>
            <ul class="mt-1">
                @foreach ($guests as $guest)
                    <li>@include('email-integration::filament.infolists.partials.meeting-attendee-row', ['state' => $guest])</li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
