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
