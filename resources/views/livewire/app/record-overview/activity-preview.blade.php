<div>
    @if ($entries->isEmpty())
        <div class="fi-record-overview-empty">
            <span class="fi-record-overview-empty-icon">
                <x-filament::icon icon="lucide-history" />
            </span>
            {{ __('filament/record-page.overview.empty_activity') }}
        </div>
    @else
        <div class="fi-record-overview-card fi-record-overview-activity">
            @include('activity-log::timeline', [
                'entries' => $entries,
                'grouped' => null,
                'registry' => $registry,
                'emptyState' => __('activity-log::messages.empty_state'),
                'hasMore' => false,
                'infiniteScroll' => false,
            ])
        </div>
    @endif
</div>
