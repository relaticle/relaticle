@use('Illuminate\Support\Facades\Date')
@props(['from' => null, 'to' => null])

@php
    $day = static fn (string $date): string => Date::parse($date)->translatedFormat(__('formats.php.date'));
    $days = $from ? (int) Date::parse($from)->diffInDays(now(auth()->user()->effectiveTimezone())->toDateString()) + 1 : null;
@endphp
{{ match (true) {
    $from && $to => __('sequences::insights.between', ['from' => $day($from), 'to' => $day($to)]),
    (bool) $to => __('sequences::insights.until', ['to' => $day($to)]),
    ! $from => __('sequences::insights.started'),
    in_array($days, [30, 90, 365], true) => __('sequences::insights.last', ['days' => $days]),
    default => __('sequences::insights.since', ['from' => $day($from)]),
} }}
