@php
    $shapes = [
        ['title' => 60, 'lines' => [95, 85, 50]],
        ['title' => 45, 'lines' => [90, 70]],
        ['title' => 70, 'lines' => [100, 95, 65]],
    ];
@endphp

<div class="fi-ta-content-loading fi-ta-skeleton">
    <div class="fi-grid fi-ta-content fi-ta-content-grid fi-ta-content-grouped">
        <div class="fi-ta-group-header">
            <span class="flex h-5 items-center"><span class="fi-ta-skeleton-bar w-36"></span></span>
        </div>

        @for ($card = 0; $card < 6; $card++)
            @php($shape = $shapes[$card % count($shapes)])

            <div class="fi-ta-record">
                <div class="fi-ta-record-content-ctn">
                    <article class="fi-note-card">
                        <div class="fi-note-card-records">
                            <span class="fi-ta-skeleton-box rounded"></span>
                            <span class="fi-ta-skeleton-bar w-20"></span>
                        </div>

                        <span class="flex h-6 items-center"><span class="fi-ta-skeleton-bar" style="width: {{ $shape['title'] }}%"></span></span>

                        <div class="fi-note-card-excerpt">
                            @foreach ($shape['lines'] as $width)
                                <span class="flex h-6 items-center"><span class="fi-ta-skeleton-bar" style="width: {{ $width }}%"></span></span>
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
