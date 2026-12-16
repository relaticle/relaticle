@php
    $lines = [[95, 85, 50], [90, 70, 0], [100, 95, 65]];
@endphp

<div class="fi-ta-content-loading fi-ta-skeleton">
    <div class="fi-grid fi-ta-content fi-ta-content-grid fi-ta-content-grouped">
        <div class="fi-ta-group-header">
            <span class="flex h-5 items-center"><span class="fi-ta-skeleton-bar w-36"></span></span>
        </div>

        @for ($card = 0; $card < $cards; $card++)
            <div class="fi-ta-record">
                <div class="fi-ta-record-content-ctn">
                    <article class="fi-note-card">
                        <div class="fi-note-card-records">
                            <span class="fi-ta-skeleton-box rounded"></span>
                            <span class="fi-ta-skeleton-bar w-20"></span>
                        </div>

                        <span class="flex h-6 items-center"><span class="fi-ta-skeleton-bar" style="width: {{ [60, 45, 70][$card % 3] }}%"></span></span>

                        <div class="fi-note-card-excerpt">
                            @foreach ($lines[$card % 3] as $width)
                                @if ($width > 0)
                                    <span class="flex h-6 items-center"><span class="fi-ta-skeleton-bar" style="width: {{ $width }}%"></span></span>
                                @endif
                            @endforeach
                        </div>

                        <footer class="fi-note-card-footer">
                            <span class="flex h-5 items-center"><span class="fi-ta-skeleton-bar w-24"></span></span>
                            <span class="flex h-5 items-center"><span class="fi-ta-skeleton-bar w-20"></span></span>
                        </footer>
                    </article>
                </div>
            </div>
        @endfor
    </div>
</div>
