<div class="fi-record-overview-card fi-record-skeleton" aria-busy="true">
    @foreach (range(1, $rows) as $row)
        <div class="fi-record-skeleton-row">
            <span class="fi-record-skeleton-dot"></span>
            <span class="fi-record-skeleton-text"></span>
            <span class="fi-record-skeleton-meta"></span>
        </div>
    @endforeach
</div>
