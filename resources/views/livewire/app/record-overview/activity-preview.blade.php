<div>
    @if ($entries->isEmpty())
        <x-app.record-overview-empty icon="lucide-history">{{ __('filament/record-page.overview.empty_activity') }}</x-app.record-overview-empty>
    @else
        <div class="fi-record-overview-card fi-record-overview-activity">
            @include('activity-log::timeline', [
                'entries' => $entries,
                'grouped' => null,
                'registry' => $registry,
                'hasMore' => false,
                'infiniteScroll' => false,
            ])
        </div>
    @endif
</div>
