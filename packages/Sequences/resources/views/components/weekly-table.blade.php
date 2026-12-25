@use('Illuminate\Support\Facades\Date')

<table>
    <caption>{{ __('sequences::insights.chart') }}</caption>
    <thead>
        <tr>
            <th scope="col">{{ __('sequences::insights.week') }}</th>
            <th scope="col">{{ __('sequences::insights.chart_started') }}</th>
            <th scope="col">{{ __('sequences::insights.chart_replied') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($weeks as $week)
            <tr>
                <th scope="row">{{ Date::parse($week['week'])->translatedFormat(__('formats.php.date')) }}</th>
                <td>{{ $week['started'] }}</td>
                <td>{{ $week['replied'] ?? '—' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
